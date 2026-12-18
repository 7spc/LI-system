<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class LaboratoryTeamPolicy
{
    public static function isolated(): bool
    {
        return app()->environment('testing')
            && config('laboratory_workspace_directory.team') === true
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && in_array(config('database.connections.pgsql.database'), ['li_browser_pilot_test', 'li_test'], true);
    }

    public static function enabled(Request $request): bool
    {
        return self::isolated() && LaboratoryWorkspaceDirectory::enabled() && config('mail.default') === 'array'
            && $request->server('REMOTE_ADDR') === '127.0.0.1' && $request->getHost() === '127.0.0.1'
            && ! $request->headers->has('Forwarded') && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host');
    }

    public static function manager(Connection $db, User $actor, string $org, OrganizationPermissionGate $gate): bool
    {
        return $gate->allows($actor->id, $org, 'staff.invite', 'laboratory')
            && $gate->allows($actor->id, $org, 'staff.revoke', 'laboratory')
            && $db->table('organization_memberships as m')
                ->join('role_assignments as a', 'a.membership_id', '=', 'm.id')
                ->join('roles as r', 'r.id', '=', 'a.role_id')
                ->where('m.organization_id', $org)->where('m.user_id', $actor->id)->where('m.status', 'active')
                ->where('a.organization_id', $org)->where('a.module_key', 'laboratory')
                ->whereNull('a.branch_id')->whereNull('a.revoked_at')
                ->where('r.organization_id', $org)->where('r.key', 'organization_admin')->exists();
    }

    // A grant or resumption never revives a session that predates the local revision.
    // Seconds are inclusive because the existing membership timestamp has second precision.
    public static function checkSession(Request $request, Connection $db, string $org): void
    {
        if (! self::isolated() && ! LaboratoryTerm::enforced()) {
            return;
        }
        $actor = $request->user();
        $membership = $db->table('organization_memberships')->where('organization_id', $org)
            ->where('user_id', $actor->id)->where('status', 'active')
            ->selectRaw('authz_version, extract(epoch from updated_at)::bigint AS changed')->first();
        abort_unless($membership && ((int) $membership->authz_version === 1
            || ($membership->changed !== null && (int) $request->session()->get('authenticated_at', 0) > (int) $membership->changed)),
            403, 'New sign-in required.', ['X-LI-Sign-In' => 'required']);
    }

    public static function role(Connection $db, string $org, string $key, string $permission, bool $create = false): ?string
    {
        $role = $db->table('roles')->where('organization_id', $org)->where('key', $key)->first(['id', 'delegable']);
        if ($role === null && $create) {
            $id = (string) Str::ulid();
            $db->table('roles')->insert(['id' => $id, 'organization_id' => $org, 'key' => $key,
                'delegable' => false, 'created_at' => now(), 'updated_at' => now()]);
            $db->table('role_permissions')->insert(['role_id' => $id, 'permission_key' => $permission]);

            return $id;
        }
        if ($role === null && $key !== 'staff') {
            return null;
        }
        // Never attach an existing role whose definition has drifted, even inside the same laboratory.
        abort_unless($role && $role->delegable === ($key === 'staff')
            && $db->table('role_permissions')->where('role_id', $role->id)->limit(2)->pluck('permission_key')->all() === [$permission], 403);

        return $role->id;
    }
}
