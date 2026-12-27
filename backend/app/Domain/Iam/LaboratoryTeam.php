<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use App\Services\Audit;
use App\Services\Provisioning;
use App\Services\TenantAccess;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class LaboratoryTeam
{
    public const REPORTS = [
        'deputy' => 'laboratory.deputy.read',
        'team' => 'laboratory.team.summary',
        'invitations' => 'laboratory.invitations.summary',
    ];

    public const PAUSED = 'paused_by_manager';

    public function __construct(
        private readonly TenantAccess $access,
        private readonly Provisioning $provisioning,
        private readonly LaboratoryTeamReader $reader,
    ) {}

    private function run(Request $request, string $org, bool $write, Closure $operation): mixed
    {
        abort_unless(LaboratoryTeamPolicy::enabled($request), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User && $request->session()->get('mfa_verified') === true
            && $request->session()->get('web_login_realm') === WebLoginRealm::ORGANIZATION, 403);
        if ($write) {
            $age = time() - (int) $request->session()->get('step_up_at', 0);
            abort_if($age < 0 || $age > config('foundation.step_up_seconds'), 403,
                'Fresh MFA required.', ['X-LI-Step-Up' => 'required']);
        }

        try {
            return $this->access->run($actor, $org, $write ? 'staff.invite' : 'organization.read',
                function (Connection $db, ?\stdClass $term) use ($actor, $org, $write, $request, $operation): mixed {
                    $db->statement("SET LOCAL statement_timeout = '2000ms'");
                    abort_unless($db->table('organizations')->where('id', $org)->where('type', 'laboratory')->exists(), 403);
                    $gate = new OrganizationPermissionGate($db);
                    LaboratoryTeamPolicy::checkSession($request, $db, $org);
                    $manager = LaboratoryTeamPolicy::manager($db, $actor, $org, $gate);
                    abort_if($write && (! $manager || ! $gate->allows($actor->id, $org, 'organization.read', 'laboratory')), 403);
                    abort_unless($request->session()->get('web_login_epoch') === WebLoginRealm::currentEpoch()
                        && WebLoginRealm::allows($actor, WebLoginRealm::ORGANIZATION), 403);

                    if (! $write && $term !== null) {
                        $request->attributes->set('laboratory.term', $term);
                    }

                    return $operation($db, $actor, $manager, $gate);
                });
        } catch (HttpExceptionInterface $denied) {
            if (in_array($denied->getStatusCode(), [403, 409], true)) {
                // The failed transaction has rolled back. Do not attach unverified tenant or target IDs.
                Audit::record($write ? 'laboratory.team.write_denied' : 'laboratory.team.read_denied', $actor->id);
            }
            throw $denied;
        } catch (QueryException) {
            abort(503, 'Team service unavailable.');
        }
    }

    public function read(Request $request, string $org, ?string $members, ?string $invitations): array
    {
        return $this->run($request, $org, false,
            function (Connection $db, User $actor, bool $manager, OrganizationPermissionGate $gate) use ($org, $members, $invitations): array {
                $deputy = ! $manager && $this->reader->deputy($db, $org, $actor->id, $gate);
                abort_if((! $manager && $invitations !== null) || (! $manager && ! $deputy && $members !== null), 403);
                $data = ['manager' => $manager, 'asOf' => time()];
                if ($db->getDatabaseName()==='li_browser_pilot_test') {
                    $id=$this->reader->eligible($db,$org)->where('m.user_id',$actor->id)->where('m.status','active')->value('m.id');
                    $role=$id ? $db->table('laboratory_workspace.demo_roles')->where('organization_id',$org)
                        ->where('member',$id)->orderByDesc('revision')->value('duty') : null;
                    $data['employee']=$id!==null;
                    $data['lis']=\App\Domain\Lis\WorkspaceAccess::allowed($manager,$role);
                }
                if ($manager || $deputy || $gate->allows($actor->id, $org, self::REPORTS['team'], 'laboratory')) {
                    $data['team'] = $this->reader->teamSummary($db, $org);
                }
                if ($manager || $deputy || $gate->allows($actor->id, $org, self::REPORTS['invitations'], 'laboratory')) {
                    $data['invitations'] = $this->reader->invitationSummary($db, $org);
                }
                if ($deputy) {
                    $data['deputy'] = true;
                    $data['members'] = $this->reader->directory($db, $org, $members);
                }
                if ($manager) {
                    $data['members'] = $this->reader->members($db, $org, $members);
                    $data['pending'] = $this->reader->pending($db, $org, $invitations);
                }
                Audit::record($manager ? 'laboratory.roster.viewed' : ($deputy ? 'laboratory.directory.viewed' : 'laboratory.access.viewed'), $actor->id, $org);

                return $data;
            });
    }

    public function invite(Request $request, string $org, string $email, int $revision): string
    {
        return $this->run($request, $org, true, function (Connection $db, User $actor) use ($org, $email, $revision): string {
            // All issuers lock the organization. No automatic replacement after cancellation or a lost response.
            $invitations = $db->table('organization_invitations')->where('organization_id', $org);
            abort_if((clone $invitations)->where('role_key', 'staff')->count() !== $revision
                || $invitations->where('recipient_hash', hash('sha256', $email))->whereNull('consumed_at')
                    ->whereNull('revoked_at')->where('expires_at', '>', now())->exists()
                || $db->table('organization_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
                    ->where('m.organization_id', $org)->where('u.email', $email)->exists(), 409);
            LaboratoryTeamPolicy::role($db, $org, 'staff', 'organization.read');

            return $this->provisioning->invite($actor, $org, $email, 'staff');
        });
    }

    public function cancel(Request $request, string $org, string $id, int $version): void
    {
        $this->run($request, $org, true, static function (Connection $db, User $actor) use ($org, $id, $version): void {
            $changed = $db->table('organization_invitations')->where('organization_id', $org)->where('id', $id)
                ->where('role_key', 'staff')->where('version', $version)->whereNull('consumed_at')
                ->whereNull('revoked_at')->where('expires_at', '>', now())
                ->update(['revoked_at' => now(), 'version' => $version + 1, 'updated_at' => now()]);
            abort_unless($changed === 1, 409);
            Audit::record('laboratory.invitation.cancelled', $actor->id, $org, $id);
        });
    }

    public function change(Request $request, string $org, string $id, int $version, string $action, array $reports): void
    {
        $this->run($request, $org, true, function (Connection $db, User $actor) use ($org, $id, $version, $action, $reports): void {
            $member = $db->table('organization_memberships')->where('organization_id', $org)->where('id', $id)
                ->lockForUpdate()->first(['user_id', 'status', 'authz_version']);
            abort_if($member === null || $member->user_id === $actor->id, 403);
            abort_if((int) $member->authz_version !== $version
                || $member->status !== ($action === 'resume' ? self::PAUSED : 'active'), 409);
            abort_unless($this->reader->eligible($db, $org)->where('m.id', $id)->exists(), 403);
            LaboratoryTeamPolicy::role($db, $org, 'staff', 'organization.read');
            $live = $db->table('role_assignments')->where('organization_id', $org)
                ->where('membership_id', $id)->whereNull('revoked_at');
            foreach (self::REPORTS as $key => $permission) {
                $roleKey = $key === 'deputy' ? 'laboratory_deputy' : 'laboratory_'.$key.'_summary';
                $enabled = $action === 'reports' && ($reports[$key] ?? false) === true;
                $role = LaboratoryTeamPolicy::role($db, $org, $roleKey, $permission, $enabled);
                if ($role === null) {
                    continue;
                }
                $assigned = (clone $live)->where('role_id', $role);
                if ($key === 'deputy' && $action === 'reports' && ! isset($reports['deputy'])) {
                    abort_if($assigned->exists(), 409);
                }
                if (! $enabled) {
                    if ($assigned->update(['revoked_at' => now(), 'updated_at' => now()]) > 0) {
                        Audit::record('laboratory.'.$key.'.removed', $actor->id, $org, $id);
                    }
                } elseif (! $assigned->exists()) {
                    if ($key === 'deputy' && LaboratoryTerm::enforced()) {
                        $limits = \App\Domain\Registration\PlanCatalog::limits($db, $actor->id);
                        $count = $db->table('role_assignments')->where('organization_id',$org)
                            ->where('role_id',$role)->whereNull('revoked_at')->count();
                        abort_if($limits !== null && $count >= $limits['deputies'],409,'Deputy capacity reached.');
                    }
                    $db->table('role_assignments')->insert([
                        'id' => (string) Str::ulid(), 'organization_id' => $org, 'membership_id' => $id,
                        'role_id' => $role, 'module_key' => 'laboratory', 'granted_by_user_id' => $actor->id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    Audit::record('laboratory.'.$key.'.granted', $actor->id, $org, $id);
                }
            }
            $db->table('organization_memberships')->where('organization_id', $org)->where('id', $id)
                ->update(['status' => $action === 'pause' ? self::PAUSED : 'active',
                    'authz_version' => $version + 1, 'updated_at' => now()]);
            Audit::record('laboratory.staff.'.$action, $actor->id, $org, $id);
        });
    }
}
