# ADR 0003 — Keycloak as the dedicated native OIDC identity provider

Date: 2026-11-14
Status: Accepted architecture decision; deployment and integration pending

## Decision
Use self-hosted Keycloak as the dedicated OpenID Connect identity provider for LI SYSTEM's Android/iOS React Native and Tauri desktop clients. Keep the existing Laravel browser session authentication, CSRF, MFA and Super Admin web privilege path unchanged during phased migration. Keycloak is **not deployed or configured** by this decision.

## Security boundary
- Keycloak authenticates identities and issues standards-based tokens; Laravel authorizes every application action using current local membership/tenant permissions and PostgreSQL FORCE RLS.
- Register **separate public clients** for Android, iOS and desktop. Use Authorization Code + PKCE S256 via system browser, no embedded secret, no password grant, no implicit grant, no embedded webview.
- Register exact redirect URIs; prefer verified app links/universal links on mobile and loopback callback for desktop with strict state/nonce validation. Disable wildcard redirects and unrestricted web origins.
- Validate JWT signature against issuer JWKS, allowed algorithms, issuer, audience, exp/nbf, token type and authorized client. Pin realm issuer; never trust role or tenant claims as authorization without Laravel database checks.
- Keep native token audience separate from privileged Super Admin web operations; reject native credentials for platform provisioning and other privileged platform endpoints.
- Refresh-token rotation/reuse detection, secure platform storage, logout, revocation, session lifetime, brute-force protections, MFA policy and audit/redaction require explicit configuration and tests.
- Protect Keycloak's administrative interface and secrets; use TLS, encrypted backups, HA topology and monitoring. No patient data in token claims.

## Migration gates
1. Define realm and client configuration as reviewable infrastructure code with secrets sourced from deployment secret management, not Git.
2. Deploy Keycloak to a private test environment with TLS and an isolated identity database; verify backups, failover and key rotation.
3. Implement Laravel bearer token verifier with trusted issuer discovery/JWKS and local role/tenant mapping. Maintain cookie auth for existing browser routes.
4. Implement React Native and Tauri platform-specific system browser, callback and OS secure storage adapters; do not import Node-only PKCE utilities directly.
5. Test expiry, issuer/audience mismatch, signing-key rollover, revoked membership, cross-tenant IDOR, stolen refresh tokens, MFA, CSRF, PKCE interception and Super Admin audience isolation.
6. Roll out to non-clinical pilot users only; approve clinical use separately.

## Alternatives
- Building a custom OAuth server: rejected due to security and maintenance risk.
- Replacing Laravel sessions immediately: rejected because it would disrupt the verified browser foundation.
- Cloud-managed identity provider: viable future alternative if operations/hosting constraints change.

See docs/security/OIDC_PROVIDER_INTEGRATION.md. No native sign-in is live.
