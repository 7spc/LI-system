<?php
declare(strict_types=1);

namespace LiSystem\Domain\Iam;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fail-closed organization permission boundary for authenticated callers.
 * Caller must supply actorUserId from verified server-side authentication,
 * never from a request parameter or header.
 *
 * IMPORTANT: This is not an authentication provider, nor a replacement for
 * PostgreSQL RLS. Every tenant data operation must use the callback connection.
 */
final class AuthorizedTenantAccess
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LaravelTenantTransaction $transactions,
    ) {}

    public function run(
        string $actorUserId,
        string $organizationId,
        string $permissionKey,
        Closure $operation,
        ?string $branchId = null,
        ?string $moduleKey = null,
    ): mixed {
        foreach ([$actorUserId, $organizationId] as $id) {
            if (!Str::isUlid($id)) {
                throw new InvalidArgumentException('Invalid ULID');
            }
        }
        if ($branchId !== null && !Str::isUlid($branchId)) {
            throw new InvalidArgumentException('Invalid branch ULID');
        }
        if (!preg_match('/^[a-z][a-z0-9_.:-]{0,119}$/D', $permissionKey)) {
            throw new InvalidArgumentException('Invalid permission key');
        }
        if ($moduleKey !== null && !preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $moduleKey)) {
            throw new InvalidArgumentException('Invalid module key');
        }

        // Context is established before checking membership because membership
        // rows themselves are RLS protected. The context is NOT authorization.
        return $this->transactions->run($organizationId, function (Connection $db) use (
            $actorUserId, $organizationId, $permissionKey, $operation, $branchId, $moduleKey
        ): mixed {
            $bindings = [$organizationId, $actorUserId, $permissionKey];
            $branchPredicate = '';
            if ($branchId !== null) {
                $branchPredicate = " AND (ra.branch_id IS NULL OR ra.branch_id = ?)
                    AND (ra.branch_id IS NULL OR EXISTS (
                        SELECT 1 FROM membership_branch_access mba
                        WHERE mba.organization_id = m.organization_id
                          AND mba.membership_id = m.id AND mba.branch_id = ?
                    ))";
                array_push($bindings, $branchId, $branchId);
            } else {
                // A branch-restricted role cannot authorize an unscoped request.
                $branchPredicate = ' AND ra.branch_id IS NULL';
            }

            $modulePredicate = '';
            if ($moduleKey !== null) {
                $modulePredicate = " AND (ra.module_key IS NULL OR ra.module_key = ?)
                    AND EXISTS (SELECT 1 FROM organization_modules om
                        WHERE om.organization_id = m.organization_id
                          AND om.module_key = ? AND om.status = 'enabled')";
                array_push($bindings, $moduleKey, $moduleKey);
            } else {
                // Module-scoped grants do not authorize module-unscoped operations.
                $modulePredicate = ' AND ra.module_key IS NULL';
            }

            $allowed = $db->selectOne(
                "SELECT 1 AS allowed FROM organization_memberships m
                 JOIN organizations o ON o.id = m.organization_id
                 JOIN users u ON u.id = m.user_id
                 JOIN role_assignments ra ON ra.organization_id = m.organization_id
                   AND ra.membership_id = m.id AND ra.revoked_at IS NULL
                 JOIN roles r ON r.id = ra.role_id
                   AND r.organization_id = m.organization_id
                 JOIN role_permissions rp ON rp.role_id = r.id
                 WHERE m.organization_id = ? AND m.user_id = ?
                   AND rp.permission_key = ?
                   AND m.status = 'active' AND o.status = 'active'
                   AND u.status = 'active'
                   {$branchPredicate} {$modulePredicate}
                 LIMIT 1",
                $bindings,
            );
            if ($allowed === null) {
                throw new RuntimeException('Access denied');
            }

            // Callback executes within the SAME transaction and RLS context.
            return $operation($db);
        });
    }
}
