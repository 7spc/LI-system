<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\LaboratoryTerm;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Mfa;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;

final readonly class ExistingManagerActivation
{
    public function __construct(private Mfa $mfa) {}

    public function activate(Connection $primary, User $actor, string $epoch, string $proof, string $code): void
    {
        abort_unless(app()->environment('local', 'testing') && config('mail.default') === 'array'
            && config('laboratory_manager_setup.existing_activation_enabled') === true && WebLoginRealm::enabled()
            && $primary->getDriverName() === 'pgsql' && $primary->getConfig('host') === '127.0.0.1'
            && $primary->getConfig('username') === 'li_app', 404);
        abort_unless(str_ends_with(strtolower($actor->email), '@example.test')
            && preg_match('/^[0-9]{6}$/D', $code) === 1
            && preg_match('/^[a-f0-9]{64}$/D', $proof) === 1, 422);

        $primary->transaction(function () use ($primary, $actor, $epoch, $proof, $code): void {
            $scope = $primary->selectOne("SELECT nullif(current_setting('li.organization_id', true), '') AS tenant", [], false);
            abort_unless($scope?->tenant === null, 409);
            $digest = hash('sha256', $proof);
            $approval = $primary->selectOne('SELECT * FROM lab_registration.lock_existing_manager_activation(?, ?, ?)',
                [$digest, $actor->id, $epoch], false);
            abort_if($approval === null, 409);

            // The normal MFA service rechecks the locked account/version and
            // consumes this fresh step in the activation transaction.
            abort_unless($this->mfa->verify($actor, $code), 422);
            $actor->refresh();
            $first = $approval->first_id;
            $primary->selectOne("SELECT set_config('li.organization_id', ?, true)", [$first], false);
            $this->assertFirstLab($primary, $actor, $first);

            $target = $approval->target_id;
            $primary->selectOne("SELECT set_config('li.organization_id', ?, true)", [$target], false);
            abort_if($primary->table('organizations')->where('id', $target)->exists(), 409);
            $member = (string) Str::ulid();
            PilotLaboratoryProvisioning::provision($primary, $target, $member, $actor->id, $approval->reviewer);
            $result = $primary->selectOne('SELECT lab_registration.record_existing_manager_activation(?, ?, ?, ?, ?, ?) AS recorded',
                [$digest, $actor->id, $epoch, $member, (int) $actor->mfa_last_step, strtoupper((string) Str::ulid())], false);
            abort_unless($result?->recorded === true, 409);
        });
    }

    private function assertFirstLab(Connection $primary, User $actor, string $first): void
    {
        $org = $primary->table('organizations')->where('id', $first)->where('type', 'laboratory')
            ->where('status', 'active')->lockForUpdate()->first(['id']);
        $membership = $primary->table('organization_memberships')->where('organization_id', $first)
            ->where('user_id', $actor->id)->where('status', 'active')->lockForUpdate()->first(['id']);
        abort_unless($org && $membership, 409);
        $assignment = $primary->table('role_assignments as a')
            ->join('roles as r', static fn ($join) => $join->on('r.id', '=', 'a.role_id')->on('r.organization_id', '=', 'a.organization_id'))
            ->where('a.organization_id', $first)->where('a.membership_id', $membership->id)
            ->where('r.key', 'organization_admin')->where('a.module_key', 'laboratory')
            ->whereNull('a.revoked_at')->whereNull('a.branch_id')->lock('FOR SHARE OF a, r')->first(['a.id']);
        abort_unless($assignment && (new OrganizationPermissionGate($primary))
            ->allows($actor->id, $first, 'staff.invite', 'laboratory'), 409);
        LaboratoryTerm::requireAccess($primary, $actor, 409);
    }
}
