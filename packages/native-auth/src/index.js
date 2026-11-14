import { randomBytes, createHash } from 'node:crypto';

/** Pure PKCE transaction helpers for Node-side tests and design verification.
 * React Native/Tauri MUST supply platform crypto, secure storage and system browser.
 * This package is NOT a production native login implementation.
 */
export const base64url = bytes => Buffer.from(bytes).toString('base64url');
export function generatePkceTransaction({ random = randomBytes } = {}) {
  const verifier = base64url(random(32));
  const state = base64url(random(32));
  const nonce = base64url(random(32));
  const challenge = base64url(createHash('sha256').update(verifier,'ascii').digest());
  return Object.freeze({ verifier, challenge, state, nonce });
}
export function buildAuthorizationUrl({ issuerAuthorizationEndpoint, clientId, redirectUri, scope = 'openid profile', transaction }) {
  const endpoint = new URL(issuerAuthorizationEndpoint);
  const redirect = new URL(redirectUri);
  if (endpoint.protocol !== 'https:' || endpoint.username || endpoint.password || endpoint.hash || endpoint.search) throw new TypeError('Invalid HTTPS authorization endpoint');
  if (!['https:', 'http:'].includes(redirect.protocol) || (redirect.protocol === 'http:' && !['127.0.0.1','localhost','[::1]'].includes(redirect.hostname))) throw new TypeError('Invalid redirect URI');
  if (!clientId || !transaction || !/^[A-Za-z0-9_-]{43,128}$/.test(transaction.verifier)) throw new TypeError('Missing PKCE transaction');
  endpoint.searchParams.set('response_type','code');
  endpoint.searchParams.set('client_id',clientId);
  endpoint.searchParams.set('redirect_uri',redirectUri);
  endpoint.searchParams.set('scope',scope);
  endpoint.searchParams.set('state',transaction.state);
  endpoint.searchParams.set('nonce',transaction.nonce);
  endpoint.searchParams.set('code_challenge',transaction.challenge);
  endpoint.searchParams.set('code_challenge_method','S256');
  return endpoint.toString();
}
export function verifyAuthorizationResponse({ expectedState, returnedState, code, error }) {
  if (!expectedState || !returnedState || expectedState !== returnedState) throw new Error('Authorization state mismatch');
  if (error) throw new Error('Authorization denied');
  if (!code || typeof code !== 'string') throw new Error('Missing authorization code');
  return code;
}
