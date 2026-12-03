<?php
declare(strict_types=1);

namespace LiSystem\Domain\Iam;

use Closure;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Laravel database connection transaction boundary for tenant-scoped operations.
 *
 * This service does NOT authenticate or authorize memberships. Call only after
 * a trusted server-side membership/permission check. The callback must use
 * the provided connection, not a different Eloquent connection or DB facade.
 */
final class LaravelTenantTransaction
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function run(string $authorizedOrganizationUlid, Closure $operation): mixed
    {
        if (!preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $authorizedOrganizationUlid)) {
            throw new InvalidArgumentException('Invalid organization ULID');
        }

        if ($this->connection->getDriverName() !== 'pgsql') {
            throw new LogicException('Tenant isolation requires PostgreSQL');
        }

        if ($this->connection->transactionLevel() !== 0) {
            throw new LogicException('Existing transaction cannot establish a new tenant boundary');
        }

        return $this->connection->transaction(function (Connection $connection) use ($authorizedOrganizationUlid, $operation): mixed {
            // PostgreSQL set_config(..., true) is transaction-local (SET LOCAL).
            // Parameter binding is required; tenant context is not SQL authorization.
            $result = $connection->selectOne(
                "SELECT set_config('li.organization_id', ?, true) AS organization_id",
                [$authorizedOrganizationUlid]
            );
            if ($result === null) {
                throw new RuntimeException('Failed to set transaction-local organization context');
            }

            return $operation($connection);
        }, 1); // Do not auto-retry potentially non-idempotent clinical writes.
    }
}
