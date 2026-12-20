<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use LogicException;

final class PilotLaboratoryProvisioning
{
    public static function provision(Connection $primary, string $tenant, string $membership, string $actor, string $reviewer, string $laboratoryName = 'مختبر تجريبي'): void
    {
        $scope = $primary->selectOne("SELECT current_setting('li.organization_id', true) AS tenant", [], false);
        if ($primary->transactionLevel() < 1 || $scope?->tenant !== $tenant) {
            throw new LogicException('An authorized tenant transaction is required.');
        }
        $at = now();
        $times = ['created_at' => $at, 'updated_at' => $at];
        $primary->table('organizations')->insert($times + [
            'id' => $tenant, 'type' => 'laboratory', 'display_name' => $laboratoryName, 'status' => 'active',
        ]);
        $primary->table('organization_modules')->insert($times + [
            'organization_id' => $tenant, 'module_key' => 'laboratory', 'status' => 'enabled',
        ]);
        $primary->table('organization_memberships')->insert($times + [
            'id' => $membership, 'organization_id' => $tenant, 'user_id' => $actor, 'status' => 'active',
        ]);
        foreach (['organization_admin' => ['organization.read', 'staff.invite', 'staff.revoke'], 'staff' => ['organization.read']] as $key => $permissions) {
            $role = (string) Str::ulid();
            $primary->table('roles')->insert($times + [
                'id' => $role, 'organization_id' => $tenant, 'key' => $key, 'delegable' => $key === 'staff',
            ]);
            foreach ($permissions as $permission) {
                $primary->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => $permission]);
            }
            if ($key === 'organization_admin') {
                $primary->table('role_assignments')->insert($times + [
                    'id' => (string) Str::ulid(), 'organization_id' => $tenant, 'membership_id' => $membership,
                    'role_id' => $role, 'module_key' => 'laboratory', 'granted_by_user_id' => $reviewer,
                ]);
            }
        }
    }
}
