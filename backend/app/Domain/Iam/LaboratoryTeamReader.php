<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class LaboratoryTeamReader
{
    private const LIMIT = 25;

    /** The same predicate protects the roster and the target of every membership operation. */
    public function eligible(Connection $db, string $org): Builder
    {
        $assignments = $db->table('role_assignments as a')->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.organization_id', $org)->where('r.organization_id', $org)
            ->whereColumn('a.membership_id', 'm.id')->whereNull('a.revoked_at')->selectRaw('1');

        return $db->table('organization_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $org)->whereIn('m.status', ['active', LaboratoryTeam::PAUSED])
            ->where('u.status', 'active')
            ->whereNotExists($db->table('platform_role_assignments as p')->selectRaw('1')
                ->whereColumn('p.user_id', 'u.id')->where('p.role_key', 'super_admin'))
            ->whereExists((clone $assignments)->where('r.key', 'staff')->where('r.delegable', true))
            ->whereNotExists($assignments->where(static function (Builder $invalid): void {
                $invalid->whereNotNull('a.branch_id')->orWhereNull('a.module_key')->orWhere('a.module_key', '<>', 'laboratory')
                    ->orWhereNotIn('r.key', ['staff', 'laboratory_deputy', 'laboratory_team_summary', 'laboratory_invitations_summary']);
            }));
    }

    public function deputy(Connection $db, string $org, string $actor, OrganizationPermissionGate $gate): bool
    {
        $permission = LaboratoryTeam::REPORTS['deputy'];
        if (! $gate->allows($actor, $org, $permission, 'laboratory')) {
            return false;
        }
        LaboratoryTeamPolicy::role($db, $org, 'staff', 'organization.read');
        $role = LaboratoryTeamPolicy::role($db, $org, 'laboratory_deputy', $permission);
        abort_unless($role !== null && $this->eligible($db, $org)->where('m.user_id', $actor)
            ->where('m.status', 'active')
            ->whereExists($db->table('role_assignments as deputy')->selectRaw('1')
                ->whereColumn('deputy.membership_id', 'm.id')->where('deputy.organization_id', $org)
                ->where('deputy.role_id', $role)->whereNull('deputy.revoked_at'))->exists(), 403);

        return true;
    }

    public function directory(Connection $db, string $org, ?string $after): array
    {
        if ($after !== null) {
            try {
                $cursor = Crypt::decryptString($after);
            } catch (DecryptException) {
                abort(422);
            }
            $prefix = 'directory:'.$org.':';
            $after = substr($cursor, strlen($prefix));
            abort_unless(str_starts_with($cursor, $prefix) && Str::isUlid($after), 422);
        }
        $query = $this->eligible($db, $org)->select(['m.id', 'm.status'])
            ->selectRaw('extract(epoch from m.created_at)::bigint AS joined');
        $page = $this->page($query, 'm.id', $after);
        if ($page['next'] !== null) {
            $page['next'] = Crypt::encryptString('directory:'.$org.':'.$page['next']);
        }
        foreach ($page['rows'] as $row) {
            $row->reference = strtoupper(substr($row->id, -8));
            unset($row->id);
        }

        return $page;
    }

    public function teamSummary(Connection $db, string $org): array
    {
        $counts = $this->eligible($db, $org)->selectRaw(
            "count(*) FILTER (WHERE m.status = 'active') AS active,
             count(*) FILTER (WHERE m.status = ?) AS paused,
             count(*) FILTER (WHERE m.created_at >= ?) AS recent",
            [LaboratoryTeam::PAUSED, now()->subDays(7)]
        )->first();

        return ['active' => (int) $counts->active, 'paused' => (int) $counts->paused, 'recent' => (int) $counts->recent];
    }

    public function invitationSummary(Connection $db, string $org): array
    {
        $counts = $db->table('organization_invitations')->where('organization_id', $org)->where('role_key', 'staff')
            ->selectRaw('count(*) AS issued, count(*) FILTER (WHERE consumed_at IS NOT NULL) AS accepted,
                count(*) FILTER (WHERE revoked_at IS NULL AND consumed_at IS NULL AND expires_at > ?) AS pending,
                count(*) FILTER (WHERE revoked_at IS NULL AND consumed_at IS NULL AND expires_at > ? AND expires_at <= ?) AS soon',
                [now(), now(), now()->addHours(4)])->first();

        return ['issued' => (int) $counts->issued, 'accepted' => (int) $counts->accepted,
            'pending' => (int) $counts->pending, 'soon' => (int) $counts->soon];
    }

    public function members(Connection $db, string $org, ?string $after): array
    {
        abort_unless($after === null || Str::isUlid($after), 422);
        $query = $this->eligible($db, $org)->select(['m.id', 'u.email', 'm.status', 'm.authz_version as version'])
            ->selectRaw('extract(epoch from m.created_at)::bigint AS joined');
        foreach (LaboratoryTeam::REPORTS as $key => $permission) {
            $query->selectSub(
                $db->table('role_assignments as a')->join('roles as r', 'r.id', '=', 'a.role_id')
                    ->join('role_permissions as p', 'p.role_id', '=', 'r.id')
                    ->where('a.organization_id', $org)->where('r.organization_id', $org)
                    ->whereColumn('a.membership_id', 'm.id')->whereNull('a.revoked_at')
                    ->where('p.permission_key', $permission)->selectRaw('count(*) > 0'),
                $key
            );
        }

        return $this->page($query, 'm.id', $after);
    }

    public function pending(Connection $db, string $org, ?string $after): array
    {
        $query = $db->table('organization_invitations')->where('organization_id', $org)->where('role_key', 'staff')
            ->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now())
            ->select(['id', 'version'])->selectRaw('extract(epoch from created_at)::bigint AS issued,
                extract(epoch from expires_at)::bigint AS expires');

        return $this->page($query, 'id', $after);
    }

    private function page(Builder $query, string $id, ?string $after): array
    {
        if ($after !== null) {
            $query->where($id, '<', $after);
        }
        $rows = $query->orderByDesc($id)->limit(self::LIMIT + 1)->get()->all();

        return ['rows' => array_slice($rows, 0, self::LIMIT),
            'next' => count($rows) > self::LIMIT ? $rows[self::LIMIT - 1]->id : null];
    }
}
