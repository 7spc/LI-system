# Native OIDC discovery verification

The `@li/native-auth` package now has a fail-closed discovery document validator. Configure an exact trusted HTTPS Keycloak realm issuer; do not derive it from user input. Fetch discovery through a TLS-validated platform HTTP stack and validate issuer, endpoint schemes, Authorization Code support and S256 support before use.

The discovery validator is platform-independent JavaScript, but the existing PKCE helper imports Node crypto and must **not** be shipped in React Native or Tauri. Implement platform-specific cryptographic randomness, SHA-256, system-browser callback, state/nonce, code exchange, secure token storage and Laravel JWT verification before enabling native authentication.

Never treat validated discovery metadata as a validated access token. This increment adds no bearer-protected Laravel routes, no live Keycloak service and no working login.
