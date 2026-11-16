<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;

/**
 * Validated post-signature Keycloak access-token profile for native clients.
 * This checks identity source only; tenant access always comes from local DB.
 */
final class KeycloakNativeTokenProfile
{
    public function assertAllowed(array $verifiedClaims, KeycloakTrustPolicy $trust): void
    {
        // Do not accept ANY native login until deployment sets and reviews
        // the native client allowlist. No fallback to issuer/audience alone.
        if ($trust->nativeClientIds === []) {
            throw new DomainException('Keycloak native clients are not configured');
        }

        $client = $verifiedClaims['azp'] ?? null;
        $typ = $verifiedClaims['typ'] ?? null;
        $jti = $verifiedClaims['jti'] ?? null;

        if ($typ !== 'Bearer'
            || !is_string($client) || $client === '' || strlen($client) > 128
            || !in_array($client, $trust->nativeClientIds, true)
            || !is_string($jti) || $jti === '' || strlen($jti) > 255
            || (isset($verifiedClaims['client_id']) && $verifiedClaims['client_id'] !== $client)) {
            throw new DomainException('Untrusted Keycloak access token profile');
        }

        // The public native HTTP API requires an explicit, independently
        // configured Keycloak assurance level. A matching signed ACR AND
        // authenticator method are required; arbitrary token roles/claims
        // cannot replace proof of a completed MFA ceremony.
        if ($trust->requiredMfaAcr !== '') {
            $amr = $verifiedClaims['amr'] ?? null;
            if (($verifiedClaims['acr'] ?? null) !== $trust->requiredMfaAcr
                || !is_array($amr)
                || !(in_array('otp', $amr, true) || in_array('webauthn', $amr, true))) {
                throw new DomainException('Required Keycloak MFA assurance missing');
            }
        }

        // The payload's roles, resource_access, realm_access, email, scope,
        // tenant and organization claims NEVER grant local permissions.
    }
}
