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
        public readonly array $nativeClientIds = [],
        public readonly string $requiredMfaAcr = '',
    ) {
        // An empty list is intentionally allowed at configuration time but
        // disables native token resolution until reviewed client IDs are set.
        if (count($nativeClientIds) > 8) {
            throw new DomainException('Invalid Keycloak native client allowlist');
        }
        foreach ($nativeClientIds as $clientId) {
            if (!is_string($clientId) || strlen($clientId) > 128
                || !preg_match('/^[A-Za-z0-9._-]+$/D', $clientId)) {
                throw new DomainException('Invalid Keycloak native client allowlist');
            }
        }
        if (count($nativeClientIds) !== count(array_unique($nativeClientIds, SORT_STRING))) {
            throw new DomainException('Duplicate Keycloak native client IDs');
        }
        if (strlen($requiredMfaAcr) > 128 || ($requiredMfaAcr !== '' &&
            (!preg_match('/^[A-Za-z0-9:._-]+$/D', $requiredMfaAcr)
                || in_array($requiredMfaAcr, ['0', '1'], true)))) {
            throw new DomainException('Invalid Keycloak MFA assurance policy');
        }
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
        $issuerPath = $issuerParts['path'] ?? '';
        // Reject ambiguous path encodings and realm traversal before constructing trust.
        // Keycloak may be hosted under a fixed prefix (for example /auth), but
        // the final path must identify exactly one literal realm segment.
        if (strlen($issuerPath) > 1024
            || !preg_match('~^/(?:[A-Za-z0-9._-]+/)*realms/[A-Za-z0-9._-]+$~D', $issuerPath)
            || str_contains($issuerPath, '/./') || str_contains($issuerPath, '/../')
            || str_contains($issuerPath, '//')
            || preg_match('~(?:^|/)(?:\\.|\\.\\.)(?:/|$)~D', $issuerPath)
            || $jwksParts['path'] !== $issuerPath.'/protocol/openid-connect/certs') {
            throw new DomainException('JWKS path must belong to the configured realm');
        }
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) getenv('LI_KEYCLOAK_ISSUER'),
            (string) getenv('LI_KEYCLOAK_API_AUDIENCE'),
            (string) getenv('LI_KEYCLOAK_JWKS_URL'),
            (string) getenv('LI_KEYCLOAK_NATIVE_CLIENT_IDS') === '' ? []
                : explode(',', (string) getenv('LI_KEYCLOAK_NATIVE_CLIENT_IDS')),
        );
    }
}
