<?php

declare(strict_types=1);

/** @return array{started_at: string, chosen_plan_revision: int, tier: string, period: string}|null */
function fixtureActivate(string $context): ?array
{
    $digest = setupContextDigest($context);
    if ($digest === null) {
        return null;
    }

    $db = fixtureConnection('setup_exchange');
    $stmt = $db->prepare('SELECT started_at, chosen_plan_revision, tier, period FROM setup_fixture.activate_lab(?)');
    $stmt->execute([$digest]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? fixtureActivationResult($row) : null;
}

/** @return array{started_at: string, chosen_plan_revision: int, tier: string, period: string} */
function fixtureActivationResult(array $row): array
{
    return [
        'started_at' => (string) $row['started_at'],
        'chosen_plan_revision' => (int) $row['chosen_plan_revision'],
        'tier' => (string) $row['tier'],
        'period' => (string) $row['period'],
    ];
}
