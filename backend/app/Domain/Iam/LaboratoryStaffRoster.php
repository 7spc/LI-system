<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use App\Services\Audit;
use App\Services\TenantAccess;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use stdClass;

final class LaboratoryStaffRoster
{
    private const PAGE_SIZE = 25;

    public function __construct(private readonly TenantAccess $access) {}

    public static function canView(Connection $db, User $actor, string $organization): bool
    {
        return LaboratoryWorkspaceDirectory::enabled()
            && (new OrganizationPermissionGate($db))->allows($actor->id, $organization, 'staff.invite', 'laboratory');
    }

    public static function canRevoke(Connection $db, User $actor, string $organization): bool
    {
        return (new OrganizationPermissionGate($db))->allows($actor->id, $organization, 'staff.revoke', 'laboratory');
    }

    /** @return array{canRevoke: bool, laboratory: stdClass, organization: string, members: list<stdClass>, after: ?string, next: ?string} */
    public function page(Request $request): array
    {
        abort_unless(LaboratoryWorkspaceDirectory::enabled(), 404);
        $actor = $request->user();
        $organization = $request->query('organization');
        $after = $request->query('after');
        abort_unless($actor instanceof User, 401);
        abort_unless(is_string($organization) && ($after === null
            || (is_string($after) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $after) === 1)), 404);

        return $this->access->run($actor, $organization, 'organization.read',
            function (Connection $db) use ($actor, $organization, $after): array {
                abort_unless(self::canView($db, $actor, $organization), 403);
                $laboratory = $db->table('organizations')->where('id', $organization)
                    ->where('type', 'laboratory')->first(['display_name']);
                abort_if($laboratory === null, 404);

                $query = $db->table('organization_memberships as m')
                    ->join('users as u', 'u.id', '=', 'm.user_id')
                    ->where('m.organization_id', $organization)
                    ->where('m.status', 'active')
                    ->whereExists(static function (Builder $assignments): void {
                        $assignments->selectRaw('1')->from('role_assignments as ra')
                            ->join('roles as r', function ($join): void {
                                $join->on('r.organization_id', '=', 'ra.organization_id')
                                    ->on('r.id', '=', 'ra.role_id');
                            })
                            ->whereColumn('ra.organization_id', 'm.organization_id')
                            ->whereColumn('ra.membership_id', 'm.id')
                            ->whereNull('ra.revoked_at')->where('r.key', 'staff')
                            ->where(function (Builder $scopes): void {
                                $scopes->whereNull('ra.module_key')->orWhere('ra.module_key', 'laboratory');
                            });
                    });
                if ($after !== null) {
                    $query->where('m.id', '>', $after);
                }

                $rows = $query->orderBy('m.id')->limit(self::PAGE_SIZE + 1)
                    ->get(['m.id as membership_id', 'u.email'])->values()->all();
                Audit::record('organization.staff_roster.viewed', $actor->id, $organization);

                return [
                    'laboratory' => $laboratory,
                    'canRevoke' => self::canRevoke($db, $actor, $organization),
                    'organization' => $organization,
                    'members' => array_slice($rows, 0, self::PAGE_SIZE),
                    'after' => $after,
                    'next' => count($rows) > self::PAGE_SIZE ? $rows[self::PAGE_SIZE - 1]->membership_id : null,
                ];
            });
    }
}
