<?php

declare(strict_types=1);

namespace App\Security;

use App\Models\User;

/**
 * Short-lived result of signature/client/issuer verification and a local
 * subject-link lookup. This value is NOT a bearer credential, and by itself
 * confers no tenant or clinical permission.
 *
 * Only an internal service that directly verifies the original token should
 * create/use this value. It is never accepted from HTTP request data.
 */
final readonly class VerifiedNativeIdentity
{
    public function __construct(
        public User $user,
        public string $issuer,
        public string $subject,
        public string $linkId,
    ) {
    }
}
