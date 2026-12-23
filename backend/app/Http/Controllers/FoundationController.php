<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\LaboratoryTeamPolicy;
use App\Domain\Iam\LaboratoryTerm;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\Provisioning;
use App\Services\TenantAccess;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        abort_unless($r->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $r->session()->get('mfa_verified') === true, 403);
        $d = $r->validate(['name' => 'required|string|max:200', 'email' => 'required|email|max:254', 'request_key' => 'required|uuid', 'role' => 'prohibited', 'modules' => 'prohibited', 'status' => 'prohibited']);

        return response()->json(['organization_id' => $service->create($r->user(), $d['request_key'], $d['name'], strtolower($d['email']))], 201);
    }

    public function renewAdminInvitation(Request $r, Provisioning $service): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        abort_unless($r->session()->get('web_login_realm') === WebLoginRealm::PLATFORM
            && $r->session()->get('mfa_verified') === true, 403);
        $data = $r->validate(['organization_id' => 'required|ulid', 'email' => 'required|email|max:254']);
        $service->renewAdminInvitation($r->user(), $data['organization_id'], strtolower($data['email']));

        return response()->noContent();
    }

    public function organization(Request $r, string $organization, TenantAccess $access): mixed
    {
        return $access->run($r->user(), $organization, 'organization.read', function (Connection $db) use ($r, $organization) {
            LaboratoryTeamPolicy::checkSession($r, $db, $organization);

            return response()->json($db->table('organizations')->where('id', $organization)->first(['id', 'display_name', 'type', 'status']));
        });
    }

    public function laboratoryWorkspace(Request $r, TenantAccess $access): mixed
    {
        abort_unless(app()->environment('local', 'testing') && WebLoginRealm::enabled(), 404);
        $organization = $r->query('organization');
        abort_unless(is_string($organization), 404);

        return $access->run($r->user(), $organization, 'organization.read', function (Connection $db, ?\stdClass $term) use ($organization, $r) {
            LaboratoryTeamPolicy::checkSession($r, $db, $organization);
            $laboratory = $db->table('organizations')->where('id', $organization)
                ->where('type', 'laboratory')->first(['display_name', 'status']);
            abort_if($laboratory === null, 404);

            return response()->view('laboratory-workspace', [
                'laboratory' => $laboratory, 'term' => $term, 'organization' => $organization, 'team' => LaboratoryTeamPolicy::enabled($r),
            ])
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        });
    }

    public function invite(Request $r, string $organization, TenantAccess $access, Provisioning $service): mixed
    {
        abort_if(LaboratoryTeamPolicy::isolated() || LaboratoryTerm::enforced(), 404);
        $this->stepUp($r);
        $d = $r->validate(['email' => 'required|email|max:254', 'role' => 'required|in:staff', 'organization_id' => 'prohibited', 'platform_role' => 'prohibited']);

        return $access->run($r->user(), $organization, 'staff.invite', fn () => response()->json(['invitation_id' => $service->invite($r->user(), $organization, strtolower($d['email']), $d['role'])], 201));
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
        abort_if(LaboratoryTeamPolicy::isolated() || LaboratoryTerm::enforced(), 404);
        $this->stepUp($r);
        abort_unless(preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $membership), 404);

        return $access->run($r->user(), $organization, 'staff.revoke', function () use ($r, $organization, $membership): mixed {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            $member = DB::table('organization_memberships')->where('organization_id', $organization)->where('id', $membership)->lockForUpdate()->first();
            abort_unless($member !== null, 404);
            $admin = DB::table('role_assignments as a')->join('roles as r', 'r.id', '=', 'a.role_id')->where('a.membership_id', $membership)->whereNull('a.revoked_at')->where('r.key', 'organization_admin')->exists();
            abort_if($admin, 403, 'Organization administrator removal requires the separately reviewed ownership recovery process.');
            DB::table('organization_memberships')->where('id', $membership)->update(['status' => 'suspended', 'authz_version' => DB::raw('authz_version + 1'), 'updated_at' => now()]);
            DB::table('role_assignments')->where('membership_id', $membership)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            Audit::record('membership.revoked', $r->user()->id, $organization, $membership);

            return response()->noContent();
        });
    }
}
