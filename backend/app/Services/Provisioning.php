<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\LaboratoryTeamPolicy;
use App\Domain\Iam\LaboratoryTerm;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LiSystem\Domain\Iam\LaravelTenantTransaction;

final class Provisioning
{
    public function isPlatform(User $actor): bool
    {
        return $actor->status === 'active' && DB::table('platform_role_assignments')->where('user_id', $actor->id)->where('role_key', 'super_admin')->whereNull('revoked_at')->exists();
    }

    public function create(User $actor, string $requestKey, string $name, string $email): string
    {
        abort_if(LaboratoryTerm::enforced(), 404);

        return DB::transaction(function () use ($actor, $requestKey, $name, $email): string {
            IdentityLock::check($actor);
            abort_unless($this->isPlatform($actor), 403);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [$actor->id.':'.$requestKey]);
            $hash = hash('sha256', json_encode([$name, $email], JSON_THROW_ON_ERROR));
            $prior = DB::table('provisioning_requests')->where('actor_id', $actor->id)->where('request_key', $requestKey)->first();
            if ($prior) {
                abort_unless(hash_equals($prior->payload_hash, $hash), 409, 'Idempotency key already used.');

                return $prior->organization_id;
            }
            $org = (string) Str::ulid();
            DB::select("SELECT set_config('li.organization_id',?,true)", [$org]);
            DB::table('organizations')->insert(['id' => $org, 'type' => 'laboratory', 'display_name' => $name, 'status' => 'pending_activation', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('organization_modules')->insert(['organization_id' => $org, 'module_key' => 'laboratory', 'status' => 'enabled', 'created_at' => now(), 'updated_at' => now()]);
            foreach (['organization_admin' => ['organization.read', 'staff.invite', 'staff.revoke'], 'staff' => ['organization.read']] as $key => $permissions) {
                $role = (string) Str::ulid();
                DB::table('roles')->insert(['id' => $role, 'organization_id' => $org, 'key' => $key, 'delegable' => $key === 'staff', 'created_at' => now(), 'updated_at' => now()]);
                foreach ($permissions as $permission) {
                    DB::table('role_permissions')->insert(['role_id' => $role, 'permission_key' => $permission]);
                }
            }
            $this->invite($actor, $org, $email, 'organization_admin');
            DB::table('provisioning_requests')->insert(['actor_id' => $actor->id, 'request_key' => $requestKey, 'payload_hash' => $hash, 'organization_id' => $org]);
            Audit::record('organization.provisioned', $actor->id, $org, $org);

            return $org;
        });
    }

    public function renewAdminInvitation(User $actor, string $org, string $email): void
    {
        DB::transaction(function () use ($actor, $org, $email): void {
            IdentityLock::check($actor);
            abort_unless($this->isPlatform($actor), 403);
            DB::select("SELECT set_config('li.organization_id',?,true)", [$org]);
            $lab = DB::table('organizations')->where('id', $org)->where('type', 'laboratory')
                ->where('status', 'pending_activation')->lockForUpdate()->first();
            abort_unless($lab !== null, 409, 'No renewable invitation.');

            $invitation = DB::table('organization_invitations')->where('organization_id', $org)
                ->where('role_key', 'organization_admin')->where('recipient_hash', hash('sha256', strtolower($email)))
                ->whereNull('revoked_at')->whereNull('consumed_at')->lockForUpdate()->first();
            abort_unless($invitation !== null, 409, 'No renewable invitation.');

            // A replay after a committed renewal finds the usable replacement.
            $issuer = User::find($invitation->invited_by_user_id);
            if ($issuer && $this->isPlatform($issuer) && $invitation->inviter_security_version !== null
                && (int) $issuer->security_version === (int) $invitation->inviter_security_version
                && now()->lt($invitation->expires_at)) {
                // Only an exhausted, unsent delivery calls for a replacement.
                $failed = DB::table('notification_outbox')->where('organization_id', $org)
                    ->whereNull('sent_at')->whereNull('discarded_at')->whereNull('delivery_started_at')->where('attempts', '>=', 5);
                $delivery = (clone $failed)->where('id', $invitation->id)->first(['id']);
                if ($delivery === null) {
                    // Historical outbox IDs were generated independently. Only examine
                    // exhausted rows for this tenant and match the original token hash.
                    foreach ($failed->lazyById(50) as $candidate) {
                        try {
                            $payload = json_decode(Crypt::decryptString($candidate->encrypted_payload), true, 8, JSON_THROW_ON_ERROR);
                        } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) {
                            continue;
                        }
                        if (($payload['organization'] ?? null) === $org && is_string($payload['token'] ?? null)
                            && hash_equals($invitation->token_hash, hash('sha256', $payload['token']))) {
                            $delivery = $candidate;
                            break;
                        }
                    }
                }
                if ($delivery === null) {
                    return;
                }
                $failed->where('id', $delivery->id)->update([
                    'discarded_at' => now(), 'encrypted_payload' => Crypt::encryptString('{}'), 'updated_at' => now(),
                ]);
            }

            $this->invite($actor, $org, $email, 'organization_admin');
            Audit::record('invitation.renewed', $actor->id, $org, $invitation->id);
        });
    }

    public function invite(User $actor, string $org, string $email, string $role): string
    {
        IdentityLock::check($actor);
        $organization = DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
        abort_unless($organization !== null, 404);
        if ($role === 'organization_admin') {
            abort_unless(! LaboratoryTerm::enforced() && $this->isPlatform($actor), 403);
        } else {
            abort_unless((new OrganizationPermissionGate(DB::connection()))->allows($actor->id, $org, 'staff.invite', 'laboratory'), 403);
            LaboratoryTerm::requireAccess(DB::connection(), $actor);
        }
        $selected = DB::table('roles')->where('organization_id', $org)->where('key', $role)->first();
        abort_unless($selected && ($role === 'organization_admin' || $selected->delegable), 403);
        $recipient = hash('sha256', strtolower($email));
        DB::table('organization_invitations')->where('organization_id', $org)->where('recipient_hash', $recipient)->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        if ($role === 'staff' && LaboratoryTerm::enforced()) {
            $db = DB::connection();
            $limits = \App\Domain\Registration\PlanCatalog::limits($db, $actor->id);
            if ($limits !== null) {
                $used = app(\App\Domain\Iam\LaboratoryTeamReader::class)->eligible($db,$org)->count();
                $pending = $db->table('organization_invitations')->where('organization_id',$org)->where('role_key','staff')
                    ->whereNull('revoked_at')->whereNull('consumed_at')->where('expires_at','>',now())->count();
                abort_if($used+$pending >= $limits['staff'], 409, 'Staff capacity reached.');
            }
        }
        $id = (string) Str::ulid();
        $token = bin2hex(random_bytes(32));
        DB::table('organization_invitations')->insert(['id' => $id, 'organization_id' => $org, 'invited_by_user_id' => $actor->id, 'inviter_security_version' => $actor->security_version, 'recipient_hash' => $recipient, 'token_hash' => hash('sha256', $token), 'role_key' => $role, 'expires_at' => now()->addHours(24), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('notification_outbox')->insert(['id' => $id, 'organization_id' => $org, 'encrypted_payload' => Crypt::encryptString(json_encode(['email' => strtolower($email), 'organization' => $org, 'token' => $token], JSON_THROW_ON_ERROR)), 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Audit::record('invitation.created', $actor->id, $org, $id);

        return $id;
    }

    public function invitation(string $org, string $token, string $email): object
    {
        $candidate = DB::table('organization_invitations')->where('organization_id', $org)->where('token_hash', hash('sha256', $token));
        // Discover the identity first so lifecycle writers serialize before the organization lock.
        $issuerId = (clone $candidate)->value('invited_by_user_id');
        abort_if($issuerId === null, 422, 'Invalid invitation.');
        $inviter = User::whereKey($issuerId)->sharedLock()->first();
        abort_unless($inviter && $inviter->status === 'active', 422, 'Invalid invitation.');

        $organization = DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
        $invite = $candidate->where('invited_by_user_id', $issuerId)->lockForUpdate()->first();
        abort_unless($invite && ! $invite->consumed_at && ! $invite->revoked_at && now()->lt($invite->expires_at) && hash_equals($invite->recipient_hash, hash('sha256', strtolower($email))), 422, 'Invalid invitation.');
        abort_unless($invite->inviter_security_version !== null && (int) $invite->inviter_security_version === (int) $inviter->security_version, 422, 'Invalid invitation.');
        if ($invite->role_key === 'organization_admin') {
            abort_unless(! LaboratoryTerm::enforced() && $this->isPlatform($inviter), 422, 'Invalid invitation.');
        } else {
            abort_unless((new OrganizationPermissionGate(DB::connection()))->allows($inviter->id, $org, 'staff.invite', 'laboratory'), 422, 'Invalid invitation.');
            LaboratoryTerm::requireAccess(DB::connection(), $inviter, 422);
            if (LaboratoryTeamPolicy::isolated() || LaboratoryTerm::enforced()) {
                $db = DB::connection();
                abort_unless($invite->role_key === 'staff' && $organization?->type === 'laboratory'
                    && LaboratoryTeamPolicy::manager($db, $inviter, $org, new OrganizationPermissionGate($db))
                    && \App\Domain\Iam\WebLoginRealm::allows($inviter, \App\Domain\Iam\WebLoginRealm::ORGANIZATION), 422);
                LaboratoryTeamPolicy::role($db, $org, 'staff', 'organization.read');
            }
        }
        abort_unless(in_array($organization?->status, ['active', 'pending_activation'], true), 422, 'Invalid invitation.');

        return $invite;
    }

    public function accept(User $actor, string $org, string $token): string
    {
        return (new LaravelTenantTransaction(DB::connection()))->run($org, function () use ($actor, $org, $token): string {
            IdentityLock::check($actor);
            $invite = $this->invitation($org, $token, $actor->email);
            $role = DB::table('roles')->where('organization_id', $org)->where('key', $invite->role_key)->first();
            abort_unless($role && ($role->key === 'organization_admin' || $role->delegable), 403);
            abort_if(DB::table('organization_memberships')->where('organization_id', $org)->where('user_id', $actor->id)->exists(), 409, 'Membership already exists.');
            $member = (string) Str::ulid();
            DB::table('organization_memberships')->insert(['id' => $member, 'organization_id' => $org, 'user_id' => $actor->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_assignments')->insert(['id' => (string) Str::ulid(), 'organization_id' => $org, 'membership_id' => $member, 'role_id' => $role->id, 'module_key' => 'laboratory', 'granted_by_user_id' => $invite->invited_by_user_id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('organization_invitations')->where('id', $invite->id)->update(['consumed_at' => now(), 'updated_at' => now()]);
            if ($role->key === 'organization_admin') {
                DB::table('organizations')->where('id', $org)->where('status', 'pending_activation')->update(['status' => 'active', 'updated_at' => now()]);
            }
            Audit::record('invitation.accepted', $actor->id, $org, $member);

            return $member;
        });
    }
}
