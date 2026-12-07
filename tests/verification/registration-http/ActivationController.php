<?php

declare(strict_types=1);

use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RegistrationFixtureActivationController
{
    public function activate(Request $request, string $case, Mfa $mfa): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'tier' => 'prohibited',
            'term' => 'prohibited',
            'organization_id' => 'prohibited',
            'user_id' => 'prohibited',
        ]);

        DB::transaction(static function () use ($request, $case, $mfa, $data): void {
            $actor = $request->user();
            abort_unless($mfa->verify($actor, $data['code']), 422, 'Fresh authenticator code required.');
            $member = (string) Str::ulid();
            $context = DB::selectOne('SELECT * FROM lab_registration.take_fixture_setup(?, ?, ?, ?, ?)', [
                $case, $actor->id, $request->session()->get('web_login_epoch'), hash('sha256', $data['token']), $member,
            ], false);
            abort_if($context === null, 409, 'No current setup for this account.');

            if ($context->first_id !== null) {
                // Fixture orchestration only: both tenant IDs are derived from the
                // same locked approval. The first scope is checked read-only.
                DB::selectOne("SELECT set_config('li.organization_id', ?, true)", [$context->first_id], false);
                $first = DB::table('organizations')->where('id', $context->first_id)
                    ->where('status', 'active')->where('type', 'laboratory')->lockForUpdate()->first(['id']);
                $membership = DB::table('organization_memberships')->where('organization_id', $context->first_id)
                    ->where('user_id', $actor->id)->where('status', 'active')->lockForUpdate()->first(['id']);
                $priorAdmin = $membership === null ? null : DB::table('role_assignments as assignment')
                    ->join('roles as role', static function ($join): void {
                        $join->on('role.id', '=', 'assignment.role_id')
                            ->on('role.organization_id', '=', 'assignment.organization_id');
                    })
                    ->where('assignment.organization_id', $context->first_id)
                    ->where('assignment.membership_id', $membership->id)
                    ->where('role.key', 'organization_admin')
                    ->whereNull('assignment.revoked_at')
                    ->lock('FOR SHARE OF assignment')
                    ->first(['assignment.id']);
                abort_unless($first && $membership && $priorAdmin
                    && (new OrganizationPermissionGate(DB::connection()))->allows(
                        $actor->id, $context->first_id, 'staff.invite', 'laboratory'
                    ), 409, 'Existing manager access is not current.');

            }

            DB::selectOne("SELECT set_config('li.organization_id', ?, true)", [$context->target_id], false);
            $lab = DB::table('organizations')->where('id', $context->target_id)
                ->where('status', 'pending_activation')->where('type', 'laboratory')->lockForUpdate()->first(['id']);
            $role = DB::table('roles')->where('organization_id', $context->target_id)->where('key', 'organization_admin')->first(['id']);
            $enabled = DB::table('organization_modules')->where('organization_id', $context->target_id)
                ->where('module_key', 'laboratory')->where('status', 'enabled')->exists();
            abort_unless($lab && $role && $enabled, 409, 'Approved laboratory is not awaiting setup.');
            DB::table('organization_memberships')->insert([
                'id' => $member, 'organization_id' => $context->target_id, 'user_id' => $actor->id, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('role_assignments')->insert([
                'id' => (string) Str::ulid(), 'organization_id' => $context->target_id, 'membership_id' => $member,
                'role_id' => $role->id, 'module_key' => 'laboratory', 'granted_by_user_id' => $context->reviewer_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('organizations')->where('id', $context->target_id)->update(['status' => 'active', 'updated_at' => now()]);
            Audit::record('registration.fixture_manager_activated', $actor->id, $context->target_id, $case);
        });

        return response()->json(['status' => 'activated']);
    }
}
