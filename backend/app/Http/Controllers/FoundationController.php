<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryStaffRoster;
use App\Domain\Iam\LaboratoryWorkspaceDirectory;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\Provisioning;
use App\Services\TenantAccess;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LiSystem\Domain\Iam\LaravelTenantTransaction;

final class FoundationController
{
    private function stepUp(Request $r): void
    {
        abort_if(time() - (int) $r->session()->get('step_up_at', 0) > config('foundation.step_up_seconds'), 403, 'Fresh MFA required.', ['X-LI-Step-Up' => 'required']);
    }

    public function create(Request $r, Provisioning $service): mixed
    {
        $this->stepUp($r);
        $d = $r->validate(['name' => 'required|string|max:200', 'email' => 'required|email|max:254', 'request_key' => 'required|uuid', 'role' => 'prohibited', 'modules' => 'prohibited', 'status' => 'prohibited']);

        return response()->json(['organization_id' => $service->create($r->user(), $d['request_key'], $d['name'], strtolower($d['email']))], 201);
    }

    public function renewAdminInvitation(Request $r, Provisioning $service): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        $this->stepUp($r);
        $data = $r->validate(['organization_id' => 'required|ulid', 'email' => 'required|email|max:254']);
        $service->renewAdminInvitation($r->user(), $data['organization_id'], strtolower($data['email']));

        return response()->noContent();
    }

    public function organization(Request $r, string $organization, TenantAccess $access): mixed
    {
        return $access->run($r->user(), $organization, 'organization.read', fn () => response()->json(DB::table('organizations')->where('id', $organization)->first(['id', 'display_name', 'type', 'status'])));
    }

    public function laboratoryWorkspace(Request $r, TenantAccess $access): mixed
    {
        abort_unless(app()->environment('local', 'testing') && WebLoginRealm::enabled(), 404);
        $organization = $r->query('organization');
        abort_unless(is_string($organization), 404);

        $actor = $r->user();
        abort_unless($actor instanceof User, 401);

        return $access->run($actor, $organization, 'organization.read', function (Connection $db) use ($actor, $organization) {
            $laboratory = $db->table('organizations')->where('id', $organization)
                ->where('type', 'laboratory')->first(['display_name', 'status']);
            abort_if($laboratory === null, 404);

            return response()->view('laboratory-workspace', [
                'laboratory' => $laboratory,
                'organization' => $organization,
                'showStaffRoster' => LaboratoryStaffRoster::canView($db, $actor, $organization),
            ])
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        });
    }

    public function invite(Request $r, string $organization, TenantAccess $access, Provisioning $service): mixed
    {
        $this->stepUp($r);
        $d = $r->validate(['email' => 'required|email|max:254', 'role' => 'required|in:staff', 'organization_id' => 'prohibited', 'platform_role' => 'prohibited']);

        return $access->run($r->user(), $organization, 'staff.invite', fn () => response()->json(['invitation_id' => $service->invite($r->user(), $organization, strtolower($d['email']), $d['role'])], 201));
    }

    public function rehearseLaboratoryStaffInvitation(Request $r, string $organization, TenantAccess $access, Provisioning $service): mixed
    {
        abort_unless(LaboratoryWorkspaceDirectory::staffInvitationRehearsalEnabled(), 404);
        $this->stepUp($r);
        $actor = $r->user();
        abort_unless($actor instanceof User, 401);

        return $access->run($actor, $organization, 'staff.invite', function (Connection $db) use ($r, $actor, $organization, $service): mixed {
            abort_unless((new OrganizationPermissionGate($db))->allows($actor->id, $organization, 'organization.read', 'laboratory'), 403);
            $validator = Validator::make($r->all(), [
                'email' => ['required', 'email', 'max:254', 'ends_with:@example.invalid'],
                'role' => 'prohibited',
                'organization_id' => 'prohibited',
                'platform_role' => 'prohibited',
            ]);
            // The application's exception handler defaults to JSON. Send browser
            // forms back to the protected roster with a field error, not raw JSON.
            if (! $r->expectsJson() && $validator->fails()) {
                return redirect()->route('laboratory.workspace.staff', ['organization' => $organization], 303)
                    ->withErrors(['email' => 'Use a valid example.invalid address.'])
                    ->header('Cache-Control', 'private, no-store');
            }
            $data = $validator->validate();
            $service->rehearseStaffInvitation($actor, $organization, strtolower($data['email']));

            return redirect()->route('laboratory.workspace.staff', ['organization' => $organization], 303)
                ->with('staff_invitation_rehearsed', true)
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function registerInvite(Request $r, Provisioning $service): mixed
    {
        $d = $r->validate(['organization_id' => 'required|ulid', 'token' => 'required|string|size:64', 'email' => 'required|email|max:254', 'password' => ['required', 'confirmed', 'max:1024', Password::min(12)->mixedCase()->numbers()->symbols()], 'role' => 'prohibited', 'status' => 'prohibited']);
        (new LaravelTenantTransaction(DB::connection()))->run($d['organization_id'], function () use ($d, $service): void {
            $service->invitation($d['organization_id'], $d['token'], strtolower($d['email']));
            abort_if(User::where('email', strtolower($d['email']))->exists(), 409, 'Use the existing account to sign in.');
            $u = new User;
            $u->email = strtolower($d['email']);
            $u->password = Hash::make($d['password']);
            $u->email_verified_at = now();
            // The database supplies ordinary account status and initial counters.
            $u->save();
            Audit::record('identity.invitation_registration', $u->id);
        });

        return response()->json(['message' => 'Sign in, enroll MFA, then accept your invitation.'], 201);
    }

    public function accept(Request $r, Provisioning $service): mixed
    {
        $this->stepUp($r);
        $d = $r->validate(['organization_id' => 'required|ulid', 'token' => 'required|string|size:64', 'role' => 'prohibited', 'user_id' => 'prohibited']);
        $id = $service->accept($r->user(), $d['organization_id'], $d['token']);
        $r->session()->regenerate();

        return response()->json(['membership_id' => $id], 201);
    }

    public function revoke(Request $r, string $organization, string $membership, TenantAccess $access): mixed
    {
        return $this->revokeMembership($r, $organization, $membership, $access, false);
    }

    public function revokeLaboratoryStaff(Request $r, string $organization, string $membership, TenantAccess $access): mixed
    {
        abort_unless(LaboratoryWorkspaceDirectory::enabled(), 404);
        $r->validate(['confirm' => 'required|accepted']);

        return $this->revokeMembership($r, $organization, $membership, $access, true);
    }

    private function revokeMembership(Request $r, string $organization, string $membership, TenantAccess $access, bool $roster): mixed
    {
        $this->stepUp($r);
        abort_unless(preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $membership), 404);
        $actor = $r->user();
        abort_unless($actor instanceof User, 401);

        return $access->run($actor, $organization, 'staff.revoke', function (Connection $db) use ($actor, $organization, $membership, $roster): mixed {
            // TenantAccess holds the organization write lock before authorizing.
            if ($roster) {
                abort_unless(LaboratoryStaffRoster::canView($db, $actor, $organization)
                    && $db->table('organizations')->where('id', $organization)->where('type', 'laboratory')->exists(), 403);
            }
            $member = $db->table('organization_memberships')->where('organization_id', $organization)->where('id', $membership)
                ->lockForUpdate()->first();
            abort_unless($member !== null, 404);
            $roles = $db->table('role_assignments as a')->join('roles as r', function ($join): void {
                $join->on('r.organization_id', '=', 'a.organization_id')->on('r.id', '=', 'a.role_id');
            })->where('a.organization_id', $organization)->where('a.membership_id', $membership)->whereNull('a.revoked_at');
            $admin = (clone $roles)->where('r.key', 'organization_admin')->exists();
            abort_if($admin, 403, 'Organization administrator removal requires the separately reviewed ownership recovery process.');
            if ($roster) {
                abort_if($member->user_id === $actor->id, 403);
                abort_unless($member->status === 'active', 409, 'Membership is no longer active.');
                abort_unless((clone $roles)->where('r.key', 'staff')->whereNull('a.branch_id')
                    ->where(function ($scope): void {
                        $scope->whereNull('a.module_key')->orWhere('a.module_key', 'laboratory');
                    })->exists() && ! (clone $roles)->where('r.key', '!=', 'staff')->exists(), 403);
            }
            $db->table('organization_memberships')->where('organization_id', $organization)->where('id', $membership)
                ->update(['status' => 'suspended', 'authz_version' => DB::raw('authz_version + 1'), 'updated_at' => now()]);
            $db->table('role_assignments')->where('organization_id', $organization)->where('membership_id', $membership)
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            Audit::record('membership.revoked', $actor->id, $organization, $membership);

            if (! $roster) {
                return response()->noContent();
            }

            return redirect()->route('laboratory.workspace.staff', ['organization' => $organization], 303)
                ->with('staff_membership_revoked', true)
                ->header('Cache-Control', 'private, no-store');
        });
    }
}
