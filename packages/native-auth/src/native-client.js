import { validateOidcDiscovery } from './discovery.js';

/**
 * Portable native OAuth authorization-code + PKCE state machine.
 *
 * No Node-only cryptography, browser token storage, embedded WebView, or client
 * secret. Each platform MUST inject audited CSPRNG/SHA-256, OS secure storage,
 * TLS fetch, and a system-browser callback adapter. Native apps are not
 * wired to these adapters yet.
 */
const B64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
export function encodeBase64url(bytes) {
  if (!(bytes instanceof Uint8Array)) throw new TypeError('Expected random bytes');
  let result = '';
  for (let i = 0; i < bytes.length; i += 3) {
    const a = bytes[i], b = bytes[i + 1], c = bytes[i + 2];
    result += B64[a >>> 2];
    result += B64[((a & 3) << 4) | ((b ?? 0) >>> 4)];
    if (i + 1 < bytes.length) result += B64[((b & 15) << 2) | ((c ?? 0) >>> 6)];
    if (i + 2 < bytes.length) result += B64[c & 63];
  }
  return result;
}

function validString(value, max) {
  return typeof value === 'string' && value.length > 0 && value.length <= max;
}
function strictEqual(left, right) {
  if (typeof left !== 'string' || typeof right !== 'string') return false;
  let diff = left.length ^ right.length;
  for (let i = 0; i < Math.max(left.length, right.length); i++) {
    diff |= (left.charCodeAt(i) || 0) ^ (right.charCodeAt(i) || 0);
  }
  return diff === 0;
}
function checkedRedirect(uri, allowedSchemes) {
  if (!validString(uri, 512) || uri.includes('%') || uri.includes('..')) throw new TypeError('Unsafe native redirect');
  const u = new URL(uri);
  if (u.username || u.password || u.search || u.hash) throw new TypeError('Unsafe native redirect');
  if (u.protocol === 'http:') {
    const port = Number(u.port);
    if (!['127.0.0.1', '[::1]'].includes(u.hostname) || !Number.isInteger(port) || port < 1024 || port > 65535) {
      throw new TypeError('Only high-port loopback HTTP redirects are allowed');
    }
  } else if (u.protocol !== 'https:' && !allowedSchemes.includes(u.protocol)) {
    throw new TypeError('Unregistered native redirect scheme');
  }
  return u;
}
function callbackMatches(actual, expected) {
  return actual.protocol === expected.protocol && actual.host === expected.host
    && actual.pathname === expected.pathname && actual.username === ''
    && actual.password === '' && actual.hash === '';
}

export function createNativeOidcClient({
  issuer, discovery, clientId, redirectUri, allowedRedirectSchemes = [],
  apiOrigin, cryptoAdapter, browserAdapter, secureStore, fetcher,
  storageKey = 'li-system:native:oidc', now = Date.now,
}) {
  if (!validString(clientId, 128) || !/^[A-Za-z0-9._-]+$/.test(clientId)) {
    throw new TypeError('Invalid public native client ID');
  }
  if (!Array.isArray(allowedRedirectSchemes) || !allowedRedirectSchemes.every(s => /^[a-z][a-z0-9+.-]*:$/.test(s))) {
    throw new TypeError('Invalid registered redirect schemes');
  }
  const redirect = checkedRedirect(redirectUri, allowedRedirectSchemes);
  const endpoints = validateOidcDiscovery(discovery, { issuer, allowedAuthorizationOrigin: new URL(issuer).origin });
  if (new URL(endpoints.tokenEndpoint).origin !== new URL(issuer).origin) {
    throw new TypeError('Unexpected OIDC token endpoint origin');
  }
  const api = new URL(apiOrigin);
  if (api.protocol !== 'https:' || api.username || api.password || api.search || api.hash || api.pathname !== '/') {
    throw new TypeError('Native API origin must be trusted HTTPS');
  }
  if (!cryptoAdapter || typeof cryptoAdapter.randomBytes !== 'function' || typeof cryptoAdapter.sha256 !== 'function'
      || !browserAdapter || typeof browserAdapter.open !== 'function'
      || !secureStore || typeof secureStore.get !== 'function' || typeof secureStore.set !== 'function'
      || typeof secureStore.delete !== 'function' || typeof fetcher !== 'function'
      || typeof now !== 'function' || !validString(storageKey, 128)) {
    throw new TypeError('Required native security adapters are missing');
  }

  let pending = null;
  let refreshInFlight = null;
  async function randomToken() {
    const result = await cryptoAdapter.randomBytes(32);
    if (!(result instanceof Uint8Array) || result.length !== 32) throw new Error('Invalid platform entropy');
    return encodeBase64url(result);
  }
  async function begin() {
    if (pending) throw new Error('Authorization already in progress');
    pending = { creating: true };
    try {
      const [verifier, state, nonce] = await Promise.all([randomToken(), randomToken(), randomToken()]);
      const digest = await cryptoAdapter.sha256(verifier);
      if (!(digest instanceof Uint8Array) || digest.length !== 32) throw new Error('Invalid platform SHA-256');
      const challenge = encodeBase64url(digest);
      const authorization = new URL(endpoints.authorizationEndpoint);
      for (const [key, value] of Object.entries({
        response_type: 'code', client_id: clientId, redirect_uri: redirect.href,
        scope: 'openid profile', state, nonce, code_challenge: challenge, code_challenge_method: 'S256',
      })) authorization.searchParams.set(key, value);
      pending = { verifier, state, nonce };
      return authorization.href;
    } catch (error) {
      pending = null;
      throw error;
    }
  }
  async function tokenRequest(fields) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
      const response = await fetcher(endpoints.tokenEndpoint, {
        method: 'POST', redirect: 'error', credentials: 'omit', cache: 'no-store',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
        body: new URLSearchParams(fields).toString(), signal: controller.signal,
      });
      if (!response?.ok || typeof response.text !== 'function') throw new Error('OIDC token exchange failed');
      const raw = await response.text();
      if (!validString(raw, 16384)) throw new Error('Invalid OIDC token response');
      const value = JSON.parse(raw);
      if (!value || typeof value !== 'object' || Array.isArray(value)
        || value.token_type !== 'Bearer'
        || !validString(value.access_token, 16384)
        || !/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(value.access_token)
        || !validString(value.refresh_token, 8192)
        || !Number.isInteger(value.expires_in) || value.expires_in < 30 || value.expires_in > 3600) {
        throw new Error('Untrusted OIDC token response');
      }
      return {
        accessToken: value.access_token,
        refreshToken: value.refresh_token,
        expiresAt: now() + value.expires_in * 1000,
      };
    } finally {
      clearTimeout(timeout);
    }
  }
  async function complete(callbackUrl) {
    const transaction = pending;
    pending = null; // One-time consumption even if callback validation fails.
    if (!transaction || transaction.creating || !validString(callbackUrl, 4096)) throw new Error('No pending authorization');
    const callback = new URL(callbackUrl);
    if (!callbackMatches(callback, redirect) || callback.searchParams.getAll('state').length !== 1
      || !strictEqual(callback.searchParams.get('state'), transaction.state)
      || callback.searchParams.has('error') || callback.searchParams.getAll('code').length !== 1) {
      throw new Error('Invalid or mismatched authorization callback');
    }
    const code = callback.searchParams.get('code');
    if (!validString(code, 2048)) throw new Error('Invalid authorization code');
    const session = await tokenRequest({
      grant_type: 'authorization_code', client_id: clientId,
      redirect_uri: redirect.href, code, code_verifier: transaction.verifier,
    });
    await secureStore.set(storageKey, JSON.stringify(session));
    return Object.freeze({ authenticated: true, expiresAt: session.expiresAt });
  }
  async function login() {
    const url = await begin();
    try {
      const callbackUrl = await browserAdapter.open(url, redirect.href);
      return await complete(callbackUrl);
    } catch (error) {
      pending = null;
      throw error;
    }
  }
  async function storedSession() {
    const saved = await secureStore.get(storageKey);
    if (saved === null || saved === undefined) return null;
    try {
      const session = JSON.parse(saved);
      if (!session || !validString(session.accessToken, 16384) || !validString(session.refreshToken, 8192)
        || !Number.isSafeInteger(session.expiresAt)) throw new Error('Invalid stored session');
      return session;
    } catch {
      await secureStore.delete(storageKey);
      throw new Error('Invalid secure session');
    }
  }
  async function refresh() {
    if (refreshInFlight) return refreshInFlight;
    refreshInFlight = (async () => {
      const old = await storedSession();
      if (!old) throw new Error('No native session');
      try {
        const updated = await tokenRequest({
          grant_type: 'refresh_token', client_id: clientId, refresh_token: old.refreshToken,
        });
        if (strictEqual(old.refreshToken, updated.refreshToken)) {
          throw new Error('Refresh token was not rotated');
        }
        await secureStore.set(storageKey, JSON.stringify(updated));
        return Object.freeze({ authenticated: true, expiresAt: updated.expiresAt });
      } catch {
        await secureStore.delete(storageKey);
        throw new Error('Native session refresh rejected');
      }
    })();
    try {
      return await refreshInFlight;
    } finally {
      refreshInFlight = null;
    }
  }
  async function authorizedGet(path) {
    if (!validString(path, 256) || !path.startsWith('/') || path.startsWith('//')) throw new TypeError('Invalid native API route');
    const target = new URL(path, api.href);
    // Explicit non-clinical pilot allowlist: never send a bearer credential
    // to a third-party origin, platform admin path, or clinical endpoint.
    if (target.origin !== api.origin || target.search || target.hash
      || !/^\/api\/v1\/native\/organizations\/[0-9A-HJKMNP-TV-Z]{26}$/.test(target.pathname)) {
      throw new TypeError('Native API route is not authorized');
    }
    let session = await storedSession();
    if (!session) throw new Error('No native session');
    if (session.expiresAt <= now() + 30000) {
      await refresh();
      session = await storedSession();
    }
    const response = await fetcher(target.href, {
      method: 'GET', redirect: 'error', credentials: 'omit', cache: 'no-store',
      headers: { Authorization: 'Bearer ' + session.accessToken, Accept: 'application/json' },
    });
    if (response?.status === 401) {
      await secureStore.delete(storageKey);
    }
    return response;
  }
  async function logoutLocal() {
    pending = null;
    await secureStore.delete(storageKey);
    // Server-side Keycloak logout/revocation requires a separate integration.
  }

  return Object.freeze({ begin, complete, login, refresh, authorizedGet, logoutLocal });
}
