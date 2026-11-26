<?php

declare(strict_types=1);

namespace App\Security;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Synthetic offline rehearsal only. The caller must separately authenticate
 * and authorize the operator; a User snapshot is not proof of MFA or approval.
 * Never provision an owner connection to HTTP or background workers.
 */
final class PlatformRoleLifecycle
{
    public function setRevoked(User $operator, string $targetId, bool $revoked): bool
    {
        if (! app()->environment('testing') || config('foundation.platform_role_lifecycle_test_enabled') !== true) {
            throw new LogicException('Platform role lifecycle rehearsal is disabled.');
        }
        $owner = DB::connection('owner');
        if ($owner->getDatabaseName() !== 'li_test') {
            throw new LogicException('Platform role lifecycle requires synthetic database.');
        }
        if ($operator->id === $targetId || ! preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $targetId)) {
            throw new DomainException('Platform role change not authorized.');
        }

        return $owner->transaction(function () use ($owner, $operator, $targetId, $revoked): bool {
            $owner->statement("SET LOCAL lock_timeout = '2s'");
            $owner->statement("SET LOCAL statement_timeout = '5s'");
            // Serialize reviewed lifecycle writers with the one-time bootstrap.
            $owner->select('SELECT pg_advisory_xact_lock(872431001)');
            // Stable identity-first locking, before any assignment row lock.
            $users = $owner->table('users')->whereIn('id', [$operator->id, $targetId])
                ->orderBy('id')->lockForUpdate()->get(['id', 'status', 'security_version', 'email_verified_at', 'mfa_confirmed_at', 'mfa_secret'])->keyBy('id');
            $actor = $users->get($operator->id);
            $target = $users->get($targetId);
            if ($actor === null || $target === null || $actor->status !== 'active'
                || $actor->email_verified_at === null || $actor->mfa_confirmed_at === null || ! $actor->mfa_secret
                || (int) $actor->security_version !== (int) $operator->security_version) {
                throw new DomainException('Platform role change not authorized.');
            }
            $actorRoles = $owner->table('platform_role_assignments')->where('user_id', $actor->id)
                ->where('role_key', 'super_admin')->whereNull('revoked_at')->lockForUpdate()->get(['id']);
            if ($actorRoles->count() !== 1) {
                throw new DomainException('Platform role change not authorized.');
            }

            // Never promote an ordinary identity or guess among duplicate history.
            $roles = $owner->table('platform_role_assignments')->where('user_id', $targetId)
                ->where('role_key', 'super_admin')->lockForUpdate()->get(['id', 'revoked_at']);
            if ($roles->count() !== 1 || (! $revoked && ($target->status !== 'active'
                || $target->email_verified_at === null || $target->mfa_confirmed_at === null || ! $target->mfa_secret))) {
                throw new DomainException('Platform role change not authorized.');
            }
            $role = $roles->first();
            if (($role->revoked_at !== null) === $revoked) {
                return false;
            }

            // H1 triggers advance the security and recovery versions.
            $owner->table('platform_role_assignments')->where('id', $role->id)->update([
                'revoked_at' => $revoked ? now() : null,
                'updated_at' => now(),
            ]);
            $owner->table('sessions')->where('user_id', $targetId)->delete();
            $owner->table('audit_events')->insert([
                'id' => (string) Str::ulid(),
                'actor_id' => $actor->id,
                'organization_id' => null,
                'event' => $revoked ? 'platform.role_revoked' : 'platform.role_restored',
                'target_id' => $targetId,
                'created_at' => now(),
            ]);

            return true;
        });
    }
}
