# OIDC native identity integration contract

Status: **blocked on provider selection and security review**. The PKCE utility under packages/native-auth is a Node reference implementation, not a React Native/Tauri login adapter. Do not bundle Node crypto or Buffer assumptions into native builds.

## Configuration required
- Trusted issuer URL, discovery URL, allowed authorization/token/JWKS endpoints and pinned audiences.
- Public client IDs for Android, iOS and desktop, with exact redirect URIs registered at the provider.
- Native platform CSPRNG/SHA-256 adapter, system-browser authorization flow, verified callback handling and ephemeral transaction state.
- Secure OS credential storage; short-lived access tokens, refresh rotation and reuse detection.
- Backend JWT verification via trusted discovery/JWKS and key rotation, strict issuer/audience/expiry/nbf/algorithm validation, revocation and tenant-role lookup.
- Explicit Super Admin audience exclusion for native clients; separate browser MFA privilege path.

## Fail-closed deployment gate
No provider, client ID or backend verifier has been selected/implemented. No native sign-in UI or clinical data access may be enabled. The existing Laravel cookie session and CSRF middleware remain authoritative for browser flows. Run device tests for callback interception, PKCE downgrade, cross-tenant access, replay, revoked sessions, MFA and token storage before release.
