<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;

/**
 * Strict, transport-only Authorization header parser.
 * Parsing is not authentication: no bearer routes or middleware are enabled.
 */
final class BearerAuthorizationHeader
{
    public function extract(?string $authorization): string
    {
        if ($authorization === null || strlen($authorization) > 16400
            || !preg_match('/^Bearer ([A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+)$/D', $authorization, $matches)
            || strlen($matches[1]) > 16384) {
            throw new DomainException('Invalid bearer authorization');
        }

        return $matches[1];
    }
}
