# Laravel OIDC access-token verification increment

`App\\Security\\OidcAccessTokenVerifier` is a standalone verifier for RS256-signed JWTs using a **trusted, externally fetched JWKS**. It checks signature, key ID, issuer, audience, expiry, issued-at, optional not-before and subject. No bearer middleware or endpoint is enabled. This code is **not yet security-reviewed or integration-tested** and must not be used to authorize patient access.

Before activation: verify RSA/SPKI DER against known test vectors and hostile inputs; enforce trusted Keycloak discovery and JWKS TLS/caching/key rollover; verify provider-specific token type and client binding; map `sub` to a current local identity; check active status, security version, MFA policy, tenant membership and PostgreSQL RLS in every request. Require explicit token revocation/session semantics and reject native tokens for Super Admin routes. Use a mature, audited JOSE implementation rather than custom crypto encoding for production where feasible.

No production authorization decision may rely on untrusted token claims such as tenant, role or permissions.
