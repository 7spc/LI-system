# Portable native OIDC state machine (not activated)

This package now offers two separate entry points:

- `@li/native-auth`: existing **Node-only** PKCE reference, never bundle into React Native or Tauri.
- `@li/native-auth/native-client`: platform-neutral authorization-code/PKCE S256 state machine, callback validation, token exchange, 10-second bounded token network calls, refresh-token rotation checks, secure-storage adapter, and allowlisted non-clinical API reads.
- `@li/native-auth/discovery`: issuer-pinned OIDC discovery response validator.

The new portable module has no Node cryptography, Buffer, or browser localStorage. **It is not a standalone secure native application.** Each platform must provide independently reviewed adapters:

```js
createNativeOidcClient({
  issuer: 'https://identity.example.test/realms/li',
  discovery: verifiedDiscovery,
  clientId: reviewedNativePublicClientId,
  redirectUri: exactlyRegisteredPlatformCallback,
  allowedRedirectSchemes: ['lisystem:'], // only if explicitly registered and owned
  apiOrigin: reviewedHttpsBackendOrigin,
  cryptoAdapter: {
    randomBytes: async size => Uint8ArrayFromPlatformCSPRNG,
    sha256: async asciiVerifier => Uint8ArraySha256Digest,
  },
  browserAdapter: {
    open: async (authUrl, exactRedirectUri) => callbackUrlFromOSSystemBrowser,
  },
  secureStore: {
    get: async key => osKeychainGet(key),
    set: async (key, value) => osKeychainSet(key, value),
    delete: async key => osKeychainDelete(key),
  },
  fetcher: platformTlsValidatedFetch,
});
```

Use OS-provided native system-browser sessions, exact universal/app links or high-port loopback callbacks, secure credentials accessible only to this app, and verified production TLS. Never import `node:crypto`, embed an OAuth client secret, use an embedded WebView, or store refresh tokens in `localStorage`, Redux, unencrypted files, logs, or browser storage.

## Security behavior

The package generates fresh 256-bit verifier, CSRF state and OIDC nonce using the injected platform CSPRNG and calculates S256 with the platform SHA-256 adapter. Callbacks are checked against the exact registered redirect, one matching state, and one-time use before sending an authorization code to the issuer-pinned HTTPS token endpoint. The state is memory-only: interruption requires a new sign-in attempt.

Only bearer access/refresh tokens are stored through `secureStore`; the package does **not** treat an unverified ID token or decoded JWT claims as authorization. The Laravel backend remains authoritative for issuer/signature/MFA, revocation, tenant and object permissions. Token refresh requires a rotated refresh token and serializes concurrent refresh operations. A rejected refresh clears local session data.

`authorizedGet` can only send a bearer token to the configured HTTPS backend's existing non-clinical `/api/v1/native/organizations/{ulid}` pilot route, never to a platform-admin, clinical or foreign origin. `logoutLocal` deletes local credentials but is **not provider logout or refresh-token revocation**; real logout requires a separate tested Keycloak integration.

## Open release gates

There is no Expo secure-store/system browser/crypto adapter and no Tauri keychain/loopback/system browser adapter yet, no configured production/staging native client IDs and signed app links, and no real Keycloak host, MFA flow, key rotation, OS device tests, token revocation endpoint, device loss recovery or platform release signing. The native backend API must remain disabled (`LI_NATIVE_API_ENABLED=false`) until these are completed and independently reviewed.

Run `npm run test:native-auth` from the repository root for synthetic Node tests. These tests demonstrate state-machine behavior only; they do not constitute on-device authentication evidence.
