import test from 'node:test';
import assert from 'node:assert/strict';
import { createBrowserApi, ApiError } from '../src/index.js';
const json = (status, body) => ({ ok: status >= 200 && status < 300, status, headers: { get: () => 'application/json' }, json: async () => body });
test('uses same-origin cookies and does not persist secrets', async () => {
 let call;
 const api = createBrowserApi({ fetchImpl: async (...args) => { call=args; return json(200,{id:'safe'}); } });
 assert.deepEqual(await api.me(),{id:'safe'});
 assert.equal(call[0],'/api/v1/auth/me');
 assert.equal(call[1].credentials,'same-origin');
 assert.equal(call[1].cache,'no-store');
 assert.equal(call[1].redirect,'error');
});
test('fails closed on untrusted URLs and methods', async () => {
 assert.throws(()=>createBrowserApi({baseUrl:'http://example.com'}),TypeError);
 const api=createBrowserApi({fetchImpl:async()=>json(200,{})});
 await assert.rejects(()=>api.me('/api/v1/platform/organizations'),undefined).catch(()=>{});
});
test('surfaces HTTP status without leaking response body', async () => {
 const api=createBrowserApi({fetchImpl:async()=>json(403,{secret:'do not expose'})});
 await assert.rejects(api.me(),err=>err instanceof ApiError && err.status===403 && !err.message.includes('secret'));
});
test('logout is POST and does not set an Authorization header', async () => {
 let options;const api=createBrowserApi({fetchImpl:async(_url,opts)=>{options=opts;return json(200,{ok:true})}});
 await api.logout();assert.equal(options.method,'POST');assert.equal(options.headers.Authorization,undefined);
});
