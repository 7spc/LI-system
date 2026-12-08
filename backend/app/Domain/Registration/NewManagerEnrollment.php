<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class NewManagerEnrollment
{
    public const SESSION = 'laboratory_manager_setup';

    public function open(Session $session, string $continuation): void
    {
        $session->put(self::SESSION, Crypt::encryptString(
            hash('sha256', $session->getId()).':'.$continuation.':'.(new Google2FA)->generateSecretKey(32)
        ));
    }

    /** @return array{digest: string, secret: string}|null */
    public function resolve(Session $session): ?array
    {
        $sealed = $session->get(self::SESSION);
        if (! is_string($sealed)) {
            return null;
        }

        try {
            $parts = explode(':', Crypt::decryptString($sealed));
        } catch (DecryptException) {
            return null;
        }
        if (count($parts) !== 3 || ! hash_equals($parts[0], hash('sha256', $session->getId()))) {
            return null;
        }

        return ['digest' => hash('sha256', $parts[1]), 'secret' => $parts[2]];
    }

    public function available(Connection $primary, string $digest): bool
    {
        return $primary->selectOne(
            'SELECT lab_registration.check_or_stage_new_manager_enrollment(?, NULL, NULL, NULL, NULL) AS valid',
            [$digest], false
        )?->valid === true;
    }

    public function stage(Connection $primary, string $digest, string $secret, string $password, string $code): bool
    {
        $step = (new Google2FA)->verifyKeyNewer($secret, $code, 0, 1);
        if (! is_int($step) || ! $this->available($primary, $digest)) {
            return false;
        }

        return $primary->selectOne(
            'SELECT lab_registration.check_or_stage_new_manager_enrollment(?, ?, ?, ?, ?) AS valid',
            [$digest, Hash::make($password), Crypt::encryptString($secret), $step, strtoupper((string) Str::ulid())],
            false
        )?->valid === true;
    }
}
