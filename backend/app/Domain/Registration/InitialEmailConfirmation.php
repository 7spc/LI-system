<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Database\Connection;

final class InitialEmailConfirmation
{
    /**
     * Unwired: callers must be a separately reviewed registration workload,
     * never an HTTP runtime with migration-owner credentials.
     */
    public function confirm(Connection $primary, string $case, string $challenge, string $token): bool
    {
        foreach ([$case, $challenge] as $reference) {
            if (preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $reference) !== 1) {
                return false;
            }
        }

        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return false;
        }

        // Raw proof never reaches PostgreSQL or its query bindings.
        $row = $primary->selectOne(
            'SELECT lab_registration.confirm_initial_email(?, ?, ?) AS confirmed',
            [$case, $challenge, hash('sha256', $token)],
            false
        );

        return $row?->confirmed === true;
    }
}
