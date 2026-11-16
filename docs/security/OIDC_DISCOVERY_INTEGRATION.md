# Native OIDC discovery verification

The `@li/native-auth` package now has a fail-closed discovery document validator. Configure an exact trusted HTTPS Keycloak realm issuer; do not derive it from user input. Fetch discovery through a TLS-validated platform HTTP stack and validate issuer, endpoint schemes, Authorization Code support and S256 support before use.

The discovery validator is platform-independent JavaScript. The original Node PKCE reference still imports Node crypto and must **not** be shipped in React Native or Tauri. The separate portable `@li/native-auth/native-client` module implements an injectable state-machine for PKCE, exact callback/state verification, token exchange, rotating refresh, and secure credential storage, but it has **no installed or tested OS crypto, browser, keychain, or React Native/Tauri adapter**. Live Keycloak and Laravel token verification still require complete end-to-end testing before enabling native authentication.

Never treat validated discovery metadata as a validated access token. The backend now has a feature-disabled native organization-metadata HTTP route, not a complete live login or clinical API. No live Keycloak service, mobile login, or desktop login has been deployed.
