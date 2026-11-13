<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/**
 * Defense-in-depth organization permission evaluation.
 *
 * Call only inside an authenticated request, inside an authorized tenant
 * transaction (SET LOCAL li.organization_id), using the non-owner DB role.
 * Never accept actor IDs, organization IDs or scopes from untrusted headers.
 */
final class OrganizationPermissionGate
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function allows(
        string $actorUserId,
        string $organizationId,
        string $permission,
        ?string $moduleKey = null,
        ?string $branchId = null
    ): bool {
        if ($actorUserId === '' || $organizationId === '' || $permission === '') {
            return false;
        }
        if ($this->db->transactionLevel() < 1) {
            throw new RuntimeException('Tenant authorization requires an active transaction.');
        }
        // Never evaluate against a connection without an explicitly scoped tenant.
        $scope = $this->db->selectOne(
            "SELECT current_setting('li.organization_id', true) AS organization_id"
        );
        if (($scope->organization_id ?? null) !== $organizationId) {
            return false;
        }

        // The branch and module scopes must match the assignment, not just the
        // membership. NULL assignment scope means organization-wide delegation.
        // Only active memberships and active organizations may authorize access.
        $sql = <<<'SQL'
SELECT EXISTS (
  SELECT 1
  FROM organization_memberships m
  JOIN organizations o ON o.id = m.organization_id
  JOIN role_assignments ra
    ON ra.organization_id = m.organization_id AND ra.membership_id = m.id
  JOIN roles r ON r.id = ra.role_id AND r.organization_id = m.organization_id
  JOIN role_permissions rp ON rp.role_id = r.id
  JOIN permissions p ON p.key = rp.permission_key
  WHERE m.user_id = ?
    AND m.organization_id = ?
    AND m.status = 'active'
    AND o.status = 'active'
    AND ra.revoked_at IS NULL
    AND p.key = ?
    AND (ra.module_key IS NULL OR ra.module_key = ?)
    AND (ra.branch_id IS NULL OR ra.branch_id = ?)
    AND (CAST(? AS text) IS NULL OR EXISTS (
        SELECT 1 FROM organization_modules om
        WHERE om.organization_id = m.organization_id
          AND om.module_key = ? AND om.status = 'enabled'
    ))
    AND (CAST(? AS text) IS NULL OR EXISTS (
        SELECT 1 FROM branches b
        JOIN membership_branch_access mba
          ON mba.organization_id = b.organization_id
         AND mba.branch_id = b.id
         AND mba.membership_id = m.id
        WHERE b.organization_id = m.organization_id
          AND b.id = ? AND b.status = 'active'
    ))
) AS allowed
SQL;
        $result = $this->db->selectOne($sql, [
            $actorUserId, $organizationId, $permission,
            $moduleKey, $branchId, $moduleKey, $moduleKey, $branchId, $branchId,
        ]);

        return $result !== null && in_array($result->allowed ?? false, [true, 1, '1', 't'], true);
    }
}
