<?php
declare(strict_types=1);

namespace LiSystem\Domain\Iam;

use Closure;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Tenant-scoped PostgreSQL transaction boundary.
 *
 * IMPORTANT: The caller MUST authenticate the user, authorize active membership
 * and derive organization ULID server-side before calling. This is not authn/authz.
 * Never pass a client-supplied organization ID directly.
 */
final class TenantTransaction
{
    private bool $active = false;

    public function __construct(private readonly PDO $pdo)
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new InvalidArgumentException('PostgreSQL connection required');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Execute a closure inside a fresh transaction with SET LOCAL tenant context.
     * All SQL inside the closure must use this exact PDO connection.
     *
     * @template T
     * @param Closure(PDO):T $operation
     * @return T
     */
    public function run(string $trustedOrganizationUlid, Closure $operation): mixed
    {
        if (!preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $trustedOrganizationUlid)) {
            throw new InvalidArgumentException('Invalid organization ULID');
        }
        if ($this->active || $this->pdo->inTransaction()) {
            throw new LogicException('Nested or pre-existing transactions are not supported');
        }

        $this->active = true;
        try {
            if (!$this->pdo->beginTransaction()) {
                throw new RuntimeException('Could not start tenant transaction');
            }
            // Third argument true is equivalent to SET LOCAL, reset at commit/rollback.
            // The SQL is constant and the ULID is parameterized.
            $stmt = $this->pdo->prepare("SELECT set_config('li.organization_id', ?, true)");
            if ($stmt === false || !$stmt->execute([$trustedOrganizationUlid])) {
                throw new RuntimeException('Could not establish tenant context');
            }
            $result = $operation($this->pdo);
            if (!$this->pdo->commit()) {
                throw new RuntimeException('Tenant transaction commit failed');
            }
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (Throwable $rollbackError) {
                    throw new RuntimeException('Tenant transaction rollback failed; discard connection', 0, $rollbackError);
                }
            }
            throw $error;
        } finally {
            $this->active = false;
        }
    }
}
