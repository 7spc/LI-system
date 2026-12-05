<?php

declare(strict_types=1);

function existingFixtureKey(): string
{
    $key = hex2bin(fixtureDigest('ordinary-fixture-factor-v1', ''));
    if ($key === false) {
        throw new RuntimeException('Fixture encryption key unavailable');
    }

    return $key;
}

/** @return array{started_at: string, chosen_plan_revision: int, tier: string, period: string}|null */
function fixtureActivateExisting(string $authorization, string $application, string $code): ?array
{
    if (preg_match('/\ABearer ([0-9a-f]{64})\z/D', $authorization, $matches) !== 1 ||
        preg_match('/\A[a-z0-9-]{1,40}\z/D', $application) !== 1 ||
        preg_match('/\A[0-9]{6}\z/D', $code) !== 1) {
        return null;
    }

    $session = fixtureDigest('ordinary-fixture-session-v1', $matches[1]);
    $db = fixtureConnection('setup_exchange');
    $db->beginTransaction();
    try {
        $finish = $db->prepare('SELECT * FROM setup_fixture.finish_existing_manager(?, ?, CAST(? AS bigint))');
        $finish->execute([$session, $application, null]);
        $receipt = $finish->fetch(PDO::FETCH_ASSOC);
        if (is_array($receipt)) {
            $db->commit();
            return fixtureActivationResult($receipt);
        }

        $attempt = $db->prepare('SELECT * FROM setup_fixture.reserve_existing_attempt(?, ?)');
        $attempt->execute([$session, $application]);
        $row = $attempt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $db->commit();
            return null;
        }

        $material = hex2bin((string) $row['seed_cipher']);
        if ($material === false || strlen($material) !== 60) {
            throw new RuntimeException('Invalid fixture factor material');
        }
        $nonceBytes = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $seed = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($material, $nonceBytes), (string) $row['manager_id'], substr($material, 0, $nonceBytes), existingFixtureKey(),
        );
        if ($seed === false) {
            throw new RuntimeException('Invalid fixture factor binding');
        }

        $step = intdiv(time(), 30);
        $verifiedStep = null;
        foreach ([-1, 0, 1] as $skew) {
            if (hash_equals(fixtureTotp($seed, $step + $skew), $code)) {
                $verifiedStep = $step + $skew;
            }
        }
        if ($verifiedStep === null) {
            $db->commit();
            return null;
        }

        $finish->execute([$session, $application, $verifiedStep]);
        $receipt = $finish->fetch(PDO::FETCH_ASSOC);
        if (!is_array($receipt)) {
            // No plan, replay or stale authority: never leave behind a confirmation.
            $db->rollBack();
            return null;
        }

        $db->commit();
        return fixtureActivationResult($receipt);
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
