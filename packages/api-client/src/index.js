/**
 * Browser-only API client for existing Laravel cookie sessions.
 * Never use this client for React Native or Tauri native identity.
 * The backend, not the UI, enforces permissions and tenant isolation.
 */
export class ApiError extends Error {
  constructor(status, message) { super(message); this.name = 'ApiError'; this.status = status; }
}
export function createBrowserApi({ baseUrl = '', fetchImpl = globalThis.fetch } = {}) {
  if (typeof fetchImpl !== 'function') throw new TypeError('fetch implementation required');
  if (baseUrl && (!baseUrl.startsWith('/') || baseUrl.startsWith('//') || baseUrl.includes('?') || baseUrl.includes('#'))) {
    throw new TypeError('Only same-origin relative API paths are supported');
  }
  const base = baseUrl.replace(/\/$/, '');
  async function request(path, { method = 'GET', body, headers = {} } = {}) {
    if (!/^\/api\/v1\/[a-z0-9/-]+$/.test(path)) throw new TypeError('Invalid API path');
    const verb = method.toUpperCase();
    if (!['GET', 'POST', 'DELETE'].includes(verb)) throw new TypeError('Unsupported method');
    if (verb === 'GET' && body !== undefined) throw new TypeError('GET request cannot have body');
    const response = await fetchImpl(base + path, {
      method: verb,
      credentials: 'same-origin',
      redirect: 'error',
      cache: 'no-store',
      headers: { Accept: 'application/json', ...(body === undefined ? {} : { 'Content-Type': 'application/json' }), ...headers },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) throw new ApiError(response.status, 'API request failed');
    if (response.status === 204) return null;
    const type = response.headers.get('content-type') || '';
    if (!type.includes('application/json')) throw new ApiError(response.status, 'Unexpected response format');
    return response.json();
  }
  return Object.freeze({
    csrf: () => request('/api/v1/auth/csrf'),
    me: () => request('/api/v1/auth/me'),
    logout: () => request('/api/v1/auth/logout', { method: 'POST' }),
  });
}
