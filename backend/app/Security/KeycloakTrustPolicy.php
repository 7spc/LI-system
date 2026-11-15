<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;

/**
 * Explicit trust policy for a single configured Keycloak realm.
 * Never accept issuer, audience or JWKS URL from the incoming token.
 */
final class KeycloakTrustPolicy
{
    public function __construct(
        public readonly string $issuer,
        public readonly string $audience,
        public readonly string $jwksUrl,
    ) {
        $issuerParts = parse_url($issuer);
        $jwksParts = parse_url($jwksUrl);
        foreach ([$issuerParts, $jwksParts] as $parts) {
            if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
                || !is_string($parts['host'] ?? null)
                || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])
                || isset($parts['port'])
                || filter_var($parts['host'], FILTER_VALIDATE_IP)) {
                throw new DomainException('Invalid Keycloak HTTPS trust endpoint');
            }
        }
        if ($audience === '' || strlen($audience) > 256 || trim($audience) !== $audience) {
            throw new DomainException('Invalid API audience');
        }
        if (!hash_equals(strtolower($issuerParts['host']), strtolower($jwksParts['host']))) {
            throw new DomainException('JWKS host must match the configured issuer host');
        }
        $issuerPath = rtrim($issuerParts['path'] ?? '', '/');
        if (!str_contains($issuerPath, '/realms/') || !str_ends_with($jwksParts['path'] ?? '', '/protocol/openid-connect/certs')
            || ($jwksParts['path'] ?? '') !== $issuerPath.'/protocol/openid-connect/certs') {
            throw new DomainException('JWKS path must belong to the configured realm');
        }
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) getenv('LI_KEYCLOAK_ISSUER'),
            (string) getenv('LI_KEYCLOAK_API_AUDIENCE'),
            (string) getenv('LI_KEYCLOAK_JWKS_URL'),
        );
    }
}
