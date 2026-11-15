# Laravel OIDC access-token verification increment

`App\\Security\\OidcAccessTokenVerifier` now delegates RS256 signature verification, JWK RSA public-key parsing, cryptographic algorithm/key binding and standard JWT time checks to pinned **firebase/php-jwt v7.2.1** (BSD-3-Clause). The explicit server-side trust profile still requires a Keycloak HTTPS issuer/JWKS policy, RS256 only, bounded/canonical token encoding, a unique matching RSA key ID, supported key usage, 2048–8192-bit public modulus, plausible odd exponent, exact issuer/audience/subject and bounded token lifetime. JOSE remote key hints, unsupported critical headers and unacceptable token types are denied.

The package and its lockfile are part of the CI reproducible install and `composer audit --locked` check. Using a maintained library removes this application's handwritten ASN.1/SPKI signature implementation; **it is not a claim of formal independent cryptographic/security audit or a complete OIDC implementation**. No bearer route, native login, patient endpoint, or tenant permission has been enabled. The browser session/CSRF model is unchanged.

## Required gates before native activation

- Confirm Keycloak's actual access-token profile (`typ`, `aud`, authorized party/`azp`, token issuance policy, audience mappers, expected client IDs). Do not accept ID tokens as API access tokens. Reject unexpected token types and clients, even when signed by the same realm.
- Make the trusted issuer/JWKS lookup resilient with bounded caching, pinned network egress/DNS/IP allowlists, TLS, and key rollover. The existing `TrustedOidcJwks` prototype refuses redirects, non-HTTPS hostnames, large bodies and excessive keys, but hostname validation alone cannot prevent private-network SSRF or DNS rebinding.
- Verify link enrollment by independently proving the Keycloak subject belongs to the intended existing local account. Complete owner-only audited operator approval, revocation and recovery. A token's email, roles, tenant or permissions must never self-provision local access.
- Revalidate local status/security version, live subject-link revocation, MFA assurance, active membership, tenant role and module entitlements inside each authorized PostgreSQL transaction, using FORCE RLS. The inactive resolver's identity result is not itself a reusable authorization grant.
- Establish native PKCE, secure OS token storage, refresh/revocation semantics, rate limiting, step-up policy, independent security review, and Android/iOS/Windows integration testing. Native bearer credentials must never unlock Super Admin endpoints.

## Scope

`OidcLocalIdentityResolver` is still an inactive prototype with no API route. It can resolve only a verified, pre-linked identity to an active local user; no patient or clinical data path is exposed. Tests use generated synthetic RSA keys, malicious JWT/JWK fixtures and PostgreSQL role/mapping regressions. Runtime access to the global subject-link table remains SELECT-only. Do not enable this code for clinical use until all listed gates are implemented and validated.
