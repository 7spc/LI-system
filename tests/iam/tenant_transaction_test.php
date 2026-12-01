<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/Domain/Iam/TenantTransaction.php';

use LiSystem\Domain\Iam\TenantTransaction;

final class FakeStatement extends PDOStatement
{
    public array $values = [];
    public function execute(?array $params = null): bool
    {
        $this->values = $params ?? [];
        return true;
    }
}

final class FakePgPdo extends PDO
{
    public bool $transaction = false;
    public bool $committed = false;
    public bool $rolledBack = false;
    public string $query = '';
    public FakeStatement $statement;
    public function __construct() { $this->statement = new FakeStatement(); }
    public function getAttribute(int $attribute): mixed { return 'pgsql'; }
    public function setAttribute(int $attribute, mixed $value): bool { return true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->query = $query;
        return $this->statement;
    }
    public function commit(): bool { $this->committed = true; $this->transaction = false; return true; }
    public function rollBack(): bool { $this->rolledBack = true; $this->transaction = false; return true; }
}

function expect(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}

$ulid = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
$db = new FakePgPdo();
$service = new TenantTransaction($db);
$value = $service->run($ulid, function (PDO $connection) use ($db): string {
    expect($connection === $db, 'wrong connection');
    expect($db->transaction, 'not in transaction');
    return 'ok';
});
expect($value === 'ok' && $db->committed, 'success path failed');
expect($db->statement->values === [$ulid], 'tenant context not bound');
expect(str_contains($db->query, 'set_config'), 'context SQL missing');

$db = new FakePgPdo();
$service = new TenantTransaction($db);
try {
    $service->run($ulid, static function (PDO $connection): void { throw new RuntimeException('synthetic error'); });
    throw new RuntimeException('expected operation exception');
} catch (RuntimeException $e) {
    expect($e->getMessage() === 'synthetic error', 'wrong error');
}
expect($db->rolledBack && !$db->committed, 'rollback missing');

$db = new FakePgPdo();
$service = new TenantTransaction($db);
try {
    $service->run('../bad', static fn (PDO $connection) => null);
    throw new RuntimeException('expected ULID rejection');
} catch (InvalidArgumentException $e) {
    expect(!$db->transaction, 'transaction started for invalid ULID');
}

$db = new FakePgPdo();
$service = new TenantTransaction($db);
try {
    $service->run($ulid, function (PDO $connection) use ($service, $ulid) {
        return $service->run($ulid, static fn (PDO $connection) => null);
    });
    throw new RuntimeException('expected nesting rejection');
} catch (LogicException $e) {
    expect($db->rolledBack, 'outer rollback missing');
}

$db = new FakePgPdo();
$lower = strtolower($ulid);
(new TenantTransaction($db))->run($lower, static fn (PDO $connection) => null);
expect($db->committed && $db->statement->values === [$lower], 'lowercase ID must be preserved exactly');
foreach ([str_repeat('Z', 26), $ulid . "\n", '01ARZ3NDEKTSV4RRFFQ69G5FAI'] as $invalid) {
    $db = new FakePgPdo();
    try {
        (new TenantTransaction($db))->run($invalid, static fn (PDO $connection) => null);
        throw new RuntimeException('Expected invalid ULID rejection');
    } catch (InvalidArgumentException $e) {
        expect(!$db->transaction && !$db->committed && $db->query === '', 'invalid ID reached SQL');
    }
}

echo "Tenant transaction unit scenarios passed\n";
