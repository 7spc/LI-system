<?php
declare(strict_types=1);

// This is a contract test with a minimal fake Illuminate connection because
// Laravel is not installed in this repository. Real integration is still required.
namespace Illuminate\Database {
    class Connection {
        public string $driver = 'pgsql';
        public int $level = 0;
        public array $bindings = [];
        public bool $rolledBack = false;
        public bool $committed = false;
        public function getDriverName(): string { return $this->driver; }
        public function transactionLevel(): int { return $this->level; }
        public function selectOne(string $sql, array $bindings = []): object {
            $this->bindings = $bindings;
            if (!str_contains($sql, 'set_config')) { throw new \RuntimeException('Missing tenant context'); }
            return (object)['organization_id' => $bindings[0]];
        }
        public function transaction(\Closure $callback, int $attempts = 1): mixed {
            if ($attempts !== 1) { throw new \RuntimeException('Unsafe retries'); }
            $this->level++;
            try {
                $result = $callback($this);
                $this->committed = true;
                return $result;
            } catch (\Throwable $error) {
                $this->rolledBack = true;
                throw $error;
            } finally {
                $this->level--;
            }
        }
    }
}
namespace {
    require_once __DIR__ . '/../../backend/app/Domain/Iam/LaravelTenantTransaction.php';
    use Illuminate\Database\Connection;
    use LiSystem\Domain\Iam\LaravelTenantTransaction;

    function check(bool $condition, string $message): void {
        if (!$condition) { throw new \RuntimeException($message); }
    }

    $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    $db = new Connection();
    $boundary = new LaravelTenantTransaction($db);
    $value = $boundary->run($id, function (Connection $conn) use ($db) {
        check($conn === $db && $conn->transactionLevel() === 1, 'wrong transaction');
        return 'ok';
    });
    check($value === 'ok' && $db->committed && $db->bindings === [$id], 'success failed');

    $db = new Connection();
    $boundary = new LaravelTenantTransaction($db);
    try {
        $boundary->run($id, static function (Connection $conn) { throw new \RuntimeException('fail'); });
        throw new \RuntimeException('Expected failure');
    } catch (\RuntimeException $e) {
        check($e->getMessage() === 'fail' && $db->rolledBack, 'rollback failed');
    }

    $db = new Connection();
    $db->driver = 'mysql';
    try {
        (new LaravelTenantTransaction($db))->run($id, static fn (Connection $conn) => null);
        throw new \RuntimeException('Expected PostgreSQL rejection');
    } catch (\LogicException $e) {
        check(!$db->committed, 'unexpected commit');
    }

    $db = new Connection();
    $db->level = 1;
    try {
        (new LaravelTenantTransaction($db))->run($id, static fn (Connection $conn) => null);
        throw new \RuntimeException('Expected nesting rejection');
    } catch (\LogicException $e) {
        check(!$db->committed, 'unexpected commit');
    }

    $db = new Connection();
    try {
        (new LaravelTenantTransaction($db))->run('bad', static fn (Connection $conn) => null);
        throw new \RuntimeException('Expected ULID rejection');
    } catch (\InvalidArgumentException $e) {
        check(!$db->committed, 'unexpected commit');
    }

    $db = new Connection();
    $lower = strtolower($id);
    (new LaravelTenantTransaction($db))->run($lower, static fn (Connection $conn) => null);
    check($db->committed && $db->bindings === [$lower], 'lowercase ID must be preserved exactly');
    foreach ([str_repeat('Z', 26), $id . "\n", '01ARZ3NDEKTSV4RRFFQ69G5FAI'] as $invalid) {
        $db = new Connection();
        try {
            (new LaravelTenantTransaction($db))->run($invalid, static fn (Connection $conn) => null);
            throw new \RuntimeException('Expected invalid ULID rejection');
        } catch (\InvalidArgumentException $e) {
            check(!$db->committed && $db->bindings === [], 'invalid ID reached transaction');
        }
    }

    echo "Laravel tenant transaction contract tests passed\n";
}
