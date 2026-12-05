<?php

declare(strict_types=1);

function setupContextDigest(string $context): ?string
{
    return preg_match('/\A[0-9a-f]{64}\z/D', $context) === 1
        ? fixtureDigest('restricted-setup-context-v1', $context)
        : null;
}

function setupMfaKey(): string
{
    $key = hex2bin(fixtureDigest('setup-factor-encryption-v1', ''));
    if ($key === false) {
        throw new RuntimeException('Fixture encryption key unavailable');
    }

    return $key;
}

function fixtureTotp(string $seed, int $step): string
{
    $mac = hash_hmac('sha1', pack('J', $step), $seed, true);
    $offset = ord($mac[19]) & 15;
    $number = ((ord($mac[$offset]) & 127) << 24) | (ord($mac[$offset + 1]) << 16)
        | (ord($mac[$offset + 2]) << 8) | ord($mac[$offset + 3]);

    return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
}

function fixtureBase32(string $bytes): string
{
    $digits = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $pending = 0;
    $bits = 0;
    $result = '';
    foreach (str_split($bytes) as $byte) {
        $pending = ($pending << 8) | ord($byte);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $result .= $digits[($pending >> $bits) & 31];
        }
        $pending &= (1 << $bits) - 1;
    }

    return $bits > 0 ? $result . $digits[$pending << (5 - $bits)] : $result;
}

function fixturePassword(string $context, string $password): ?string
{
    $digest = setupContextDigest($context);
    if ($digest === null || strlen($password) < 15 || strlen($password) > 128 || str_contains($password, "\0")) {
        return null;
    }

    $db = fixtureConnection('setup_exchange');
    // Reject unavailable contexts before the expensive hash; INSERT revalidates under lock.
    $gate = $db->prepare('SELECT setup_fixture.may_begin_enrollment(?)');
    $gate->execute([$digest]);
    if ($gate->fetchColumn() !== true) {
        return null;
    }

    $seed = random_bytes(20);
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $sealed = $nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($seed, $digest, $nonce, setupMfaKey());
    $hash = password_hash($password, PASSWORD_ARGON2ID);
    $q = $db->prepare('SELECT setup_fixture.begin_enrollment(?, ?, ?)');
    $q->execute([$digest, $hash, bin2hex($sealed)]);

    return $q->fetchColumn() === true ? fixtureBase32($seed) : null;
}

function fixtureFactor(string $context, string $code): bool
{
    $digest = setupContextDigest($context);
    if ($digest === null || preg_match('/\A[0-9]{6}\z/D', $code) !== 1) {
        return false;
    }

    $db = fixtureConnection('setup_exchange');
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT seed_cipher, attempt FROM setup_fixture.reserve_factor_attempt(?)');
        $q->execute([$digest]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $db->commit();

            return false;
        }

        $sealed = hex2bin((string) $row['seed_cipher']);
        if ($sealed === false || strlen($sealed) !== 60) {
            throw new RuntimeException('Invalid fixture enrollment material');
        }
        $nonceBytes = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $seed = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($sealed, $nonceBytes), $digest, substr($sealed, 0, $nonceBytes), setupMfaKey(),
        );
        if ($seed === false) {
            throw new RuntimeException('Unable to read fixture enrollment material');
        }

        $step = intdiv(time(), 30);
        $valid = false;
        foreach ([-1, 0, 1] as $skew) {
            $valid = hash_equals(fixtureTotp($seed, $step + $skew), $code) || $valid;
        }
        if ($valid) {
            $q = $db->prepare('SELECT setup_fixture.confirm_factor(?, CAST(? AS smallint))');
            $q->execute([$digest, $row['attempt']]);
            $valid = $q->fetchColumn() === true;
        }

        $db->commit();

        return $valid;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
