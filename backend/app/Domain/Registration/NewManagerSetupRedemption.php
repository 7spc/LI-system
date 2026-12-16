<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Database\Connection;
use Illuminate\Support\Str;

final class NewManagerSetupRedemption
{
    public function redeem(Connection $primary, string $case, string $challenge, string $proof): ?string
    {
        foreach ([$case, $challenge] as $reference) {
            if (preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $reference) !== 1) {
                return null;
            }
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1) {
            return null;
        }

        $continuation = bin2hex(random_bytes(32));
        $result = $primary->selectOne('SELECT lab_registration.redeem_new_manager_setup_ticket(?, ?, ?, ?, ?) AS redeemed',
            [$case, $challenge, hash('sha256', $proof), hash('sha256', $continuation),
                strtoupper((string) Str::ulid())], false);

        return $result?->redeemed === true ? $continuation : null;
    }
}
