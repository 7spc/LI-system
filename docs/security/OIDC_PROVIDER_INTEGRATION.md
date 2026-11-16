# OIDC native identity integration contract

Status: **Keycloak selected (ADR 0003); live deployment and platform adapters pending**. The original Node PKCE helper remains a test reference. `@li/native-auth/native-client` adds a platform-neutral PKCE state machine, but it is not yet connected to React Native or Tauri OS crypto, system browser or credential storage. Do not bundle Node-only crypto into native apps.

## Configuration required
- Trusted issuer URL, discovery URL, allowed authorization/token/JWKS endpoints and pinned audiences.
- Public client IDs for Android, iOS and desktop, with exact redirect URIs registered at the provider.
- Native platform CSPRNG/SHA-256 adapter, system-browser authorization flow, verified callback handling and ephemeral transaction state.
- Secure OS credential storage; short-lived access tokens, refresh rotation and reuse detection.
- Backend JWT verification via trusted discovery/JWKS and key rotation, strict issuer/audience/expiry/nbf/algorithm validation, revocation and tenant-role lookup.
- Explicit Super Admin audience exclusion for native clients; separate browser MFA privilege path.

## Fail-closed deployment gate
Keycloak architecture, a maintained backend JWT verifier, linked local identity/tenant authorization and a disabled native metadata HTTP pilot are implemented. The native client state machine is tested only with synthetic adapters; platform SDKs, live Keycloak and device tests remain missing. No native sign-in UI or clinical data access may be enabled. The existing Laravel cookie session and CSRF middleware remain authoritative for browser flows. Run device tests for callback interception, PKCE downgrade, cross-tenant access, replay, revoked sessions, MFA and token storage before release.
