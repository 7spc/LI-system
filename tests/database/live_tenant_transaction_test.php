<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/Domain/Iam/TenantTransaction.php';

use LiSystem\Domain\Iam\TenantTransaction;

function assertTrue(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

function expectSqlState(PDO $db, string $sql, array $params, string $expectedState): void
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        throw new RuntimeException('Expected SQLSTATE ' . $expectedState . ' but statement succeeded');
    } catch (PDOException $e) {
        assertTrue($e->getCode() === $expectedState, 'Expected SQLSTATE ' . $expectedState . ', got ' . $e->getCode());
    }
}

$dsn = getenv('LI_TEST_PG_DSN');
$user = getenv('LI_TEST_PG_USER');
$password = getenv('LI_TEST_PG_PASSWORD');
if (!$dsn || !$user || $password === false) {
    fwrite(STDERR, "Missing disposable PostgreSQL CI connection variables\n");
    exit(2);
}
$db = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$tenantA = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
$tenantB = '01ARZ3NDEKTSV4RRFFQ69G5FAW';
$patientA = '01ARZ3NDEKTSV4RRFFQ69G5FAX';
$patientB = '01ARZ3NDEKTSV4RRFFQ69G5FAY';
$boundary = new TenantTransaction($db);

// No context: deny reads by RLS.
assertTrue((int) $db->query('SELECT count(*) FROM li_ci.patients')->fetchColumn() === 0, 'missing context leaked rows');

$boundary->run($tenantA, function (PDO $conn) use ($tenantA, $tenantB, $patientA, $patientB): void {
    assertTrue((int) $conn->query('SELECT count(*) FROM li_ci.patients')->fetchColumn() === 1, 'tenant A row count');
    assertTrue($conn->query('SELECT name FROM li_ci.patients')->fetchColumn() === 'synthetic A', 'tenant B leaked');

    // RLS rejects a write targeting another tenant.
    expectSqlState($conn, 'INSERT INTO li_ci.patients(organization_id,id,name) VALUES (?,?,?)',
        [$tenantB, '01ARZ3NDEKTSV4RRFFQ69G5FAZ', 'forbidden'], '42501');
});

// After transaction, connection is reused with no tenant context.
assertTrue((int) $db->query('SELECT count(*) FROM li_ci.patients')->fetchColumn() === 0, 'tenant context persisted');

// An RLS error aborts the transaction: verify the wrapper rolls back and can be reused.
$boundary->run($tenantB, function (PDO $conn): void {
    assertTrue($conn->query('SELECT name FROM li_ci.patients')->fetchColumn() === 'synthetic B', 'tenant B isolation');
});

$boundary->run($tenantA, function (PDO $conn) use ($tenantA, $patientB): void {
    // Composite FK rejects cross-tenant references even with matching patient_id in another tenant.
    expectSqlState($conn, 'INSERT INTO li_ci.orders(organization_id,id,patient_id) VALUES (?,?,?)',
        [$tenantA, '01ARZ3NDEKTSV4RRFFQ69G5FB0', $patientB], '23503');
});

assertTrue((int) $db->query('SELECT count(*) FROM li_ci.patients')->fetchColumn() === 0, 'tenant leaked after rollback');
echo "Live PostgreSQL PDO/RLS integration scenarios passed\n";
