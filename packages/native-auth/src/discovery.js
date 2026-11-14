/** Validate provider discovery before constructing an authorization request.
 * Network fetch, TLS trust and caching are the caller's responsibility.
 * This intentionally does NOT validate or exchange tokens.
 */
export function validateOidcDiscovery(document, { issuer, allowedAuthorizationOrigin } = {}) {
  if (!document || typeof document !== 'object' || Array.isArray(document)) throw new TypeError('Invalid discovery document');
  const expected = new URL(issuer);
  if (expected.protocol !== 'https:' || expected.search || expected.hash || expected.username || expected.password) throw new TypeError('Issuer must be HTTPS');
  if (document.issuer !== expected.href.replace(/\/$/, '')) throw new Error('OIDC issuer mismatch');
  const authorization = new URL(document.authorization_endpoint);
  const token = new URL(document.token_endpoint);
  const jwks = new URL(document.jwks_uri);
  for (const url of [authorization, token, jwks]) {
    if (url.protocol !== 'https:' || url.username || url.password || url.hash) throw new Error('Unsafe OIDC endpoint');
  }
  if (allowedAuthorizationOrigin && authorization.origin !== new URL(allowedAuthorizationOrigin).origin) throw new Error('Unexpected authorization origin');
  if (!Array.isArray(document.response_types_supported) || !document.response_types_supported.includes('code')) throw new Error('Authorization code not supported');
  if (!Array.isArray(document.code_challenge_methods_supported) || !document.code_challenge_methods_supported.includes('S256')) throw new Error('PKCE S256 not supported');
  return Object.freeze({ issuer: document.issuer, authorizationEndpoint: authorization.href, tokenEndpoint: token.href, jwksUri: jwks.href });
}
