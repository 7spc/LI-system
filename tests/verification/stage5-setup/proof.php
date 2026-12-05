<?php

declare(strict_types=1);

function fixtureConnection(string $role): PDO
{
    $port = getenv('LI_SETUP_PGPORT');
    $password = getenv('LI_SETUP_PG_PASSWORD');
    if (getenv('LI_SETUP_FIXTURE') !== '1' || $port === false ||
        preg_match('/\A[1-9][0-9]{3,4}\z/D', $port) !== 1 || (int) $port > 65535 ||
        $password === false || $password === '' ||
        !in_array($role, ['setup_issuer', 'setup_exchange'], true)) {
        throw new RuntimeException('Isolated fixture not configured');
    }

    return new PDO(
        'pgsql:host=127.0.0.1;port=' . $port . ';dbname=li_stage5_setup_fixture;connect_timeout=3',
        $role,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    );
}

function fixtureDigest(string $purpose, string $token): string
{
    $key = getenv('LI_SETUP_FIXTURE_KEY');
    if ($key === false || preg_match('/\A[0-9a-f]{64}\z/D', $key) !== 1) {
        throw new RuntimeException('Ephemeral fixture key required');
    }

    return hash_hmac('sha256', $purpose . ':' . $token, $key);
}

function fixtureIssue(string $case): ?string
{
    $token = bin2hex(random_bytes(32));
    $query = fixtureConnection('setup_issuer')->prepare('SELECT setup_fixture.issue(?, ?)');
    $query->execute([$case, fixtureDigest('new-lab-manager-setup-v1', $token)]);
    return $query->fetchColumn() === true ? $token : null;
}

function fixtureExchange(string $token): ?string
{
    if (preg_match('/\A[0-9a-f]{64}\z/D', $token) !== 1) {
        return null;
    }

    $context = bin2hex(random_bytes(32));
    $query = fixtureConnection('setup_exchange')->prepare('SELECT setup_fixture.exchange(?, ?)');
    $query->execute([
        fixtureDigest('new-lab-manager-setup-v1', $token),
        fixtureDigest('restricted-setup-context-v1', $context),
    ]);
    return $query->fetchColumn() === true ? $context : null;
}
