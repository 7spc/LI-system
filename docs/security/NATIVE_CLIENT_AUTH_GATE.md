# Native authentication implementation gate

Status: **partially implemented, disabled by default**. Native HTTP metadata read path has token, client, MFA and tenant gates; native login clients and production deployment remain unfinished.

Current browser identity endpoints live in backend/routes/web.php and use session cookies and CSRF. Do not reuse those browser credentials in React Native or Tauri. Do not add a static mobile token, embedded client secret, localStorage token, or disable CSRF.

Before enabling native sign-in:
1. Select and document an OIDC identity provider/authorization server and its issuer, audience, client IDs, discovery/JWKS, token algorithms and key rotation policy.
2. Use system-browser authorization code with PKCE (S256), state and nonce, strict redirect/deep-link allowlists and phishing-resistant MFA where feasible.
3. Validate access tokens on the Laravel backend (issuer, audience, signature, expiry, nbf, scopes, tenant and session revocation) and map identity to local roles via database, not client claims.
4. Implement refresh rotation/reuse detection, device secure storage, device revocation, lost-device recovery and logout.
5. Forbid native clients from platform Super Admin privileged routes using explicit server-side audience/privilege policy. Browser Super Admin requires recent MFA.
6. Test cross-tenant IDOR, stolen/expired/replayed tokens, PKCE downgrade, redirect manipulation, privilege escalation, CSRF and revocation.
7. Add contract tests and production deployment review before any patient data.

A React Native starter and Tauri shell are not evidence of native authentication. The disabled native organization-metadata HTTP route is likewise not evidence of a complete production sign-in or clinical authorization. Keep `LI_NATIVE_API_ENABLED=false` until all live Keycloak, client PKCE, JWKS egress/cache, device lifecycle, secure storage and independent release requirements have been verified.
