import test from 'node:test';
import assert from 'node:assert/strict';
import { randomBytes, createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { createNativeOidcClient } from '../src/native-client.js';

const issuer = 'https://identity.example.test/realms/li';
const tokenUrl = issuer + '/protocol/openid-connect/token';
const redirectUri = 'lisystem://auth/callback';
const organization = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
const api = 'https://api.example.test';
const discovery = {
  issuer,
  authorization_endpoint: issuer + '/protocol/openid-connect/auth',
  token_endpoint: tokenUrl,
  jwks_uri: issuer + '/protocol/openid-connect/certs',
  response_types_supported: ['code'],
  code_challenge_methods_supported: ['S256'],
};

function fixture(overrides = {}) {
  const memory = new Map();
  const calls = [];
  const opens = [];
  let refreshed = 0;
  const cryptoAdapter = {
    randomBytes: async size => new Uint8Array(randomBytes(size)),
    sha256: async input => new Uint8Array(createHash('sha256').update(input, 'ascii').digest()),
  };
  const browserAdapter = {
    open: async (url, callback) => {
      opens.push({url, callback});
      const state = new URL(url).searchParams.get('state');
      return callback + '?code=synthetic-code&state=' + encodeURIComponent(state);
    },
  };
  const secureStore = {
    get: async key => memory.get(key) ?? null,
    set: async (key, value) => { memory.set(key, value); },
    delete: async key => { memory.delete(key); },
  };
  const fetcher = async (url, options) => {
    calls.push({url, options});
    if (url === tokenUrl) {
      const body = new URLSearchParams(options.body);
      if (body.get('grant_type') === 'refresh_token') refreshed++;
      const value = body.get('grant_type') === 'refresh_token'
        ? {token_type:'Bearer',access_token:'fresh.token.signature',refresh_token:overrides.reuseRefresh ? 'initial-refresh' : 'rotated-refresh',expires_in:120}
        : {token_type:'Bearer',access_token:'access.token.signature',refresh_token:'initial-refresh',expires_in:120};
      return {ok:true,status:200,text:async()=>JSON.stringify(overrides.invalidResponse ?? value)};
    }
    return {ok:true,status:200,text:async()=>'{}'};
  };
  const client = createNativeOidcClient({
    issuer, discovery:overrides.discovery ?? discovery, clientId:'li-android',
    redirectUri, allowedRedirectSchemes:['lisystem:'], apiOrigin:api,
    cryptoAdapter:overrides.cryptoAdapter ?? cryptoAdapter,
    browserAdapter:overrides.browserAdapter ?? browserAdapter,
    secureStore:overrides.secureStore ?? secureStore, fetcher:overrides.fetcher ?? fetcher,
    now:overrides.now ?? (()=>1700000000000),
  });
  return {client, memory, calls, opens, secureStore, getRefreshed:()=>refreshed};
}

test('native PKCE code exchange validates state and stores secrets only through secure adapter', async () => {
  const f=fixture();
  const outcome=await f.client.login();
  assert.equal(outcome.authenticated,true);
  assert.equal(Object.hasOwn(outcome,'accessToken'),false);
  assert.equal(f.opens.length,1);
  const auth=new URL(f.opens[0].url);
  assert.equal(auth.searchParams.get('response_type'),'code');
  assert.equal(auth.searchParams.get('code_challenge_method'),'S256');
  assert.ok(auth.searchParams.get('nonce'));
  assert.equal(auth.searchParams.get('redirect_uri'),redirectUri);
  const posted=f.calls[0];
  assert.equal(posted.url,tokenUrl);
  assert.equal(posted.options.redirect,'error');
  assert.equal(posted.options.credentials,'omit');
  const body=new URLSearchParams(posted.options.body);
  const challenge=createHash('sha256').update(body.get('code_verifier'),'ascii').digest('base64url');
  assert.equal(challenge,auth.searchParams.get('code_challenge'));
  assert.equal(body.get('client_secret'),null);
  assert.ok(f.memory.size===1);
  assert.equal(JSON.parse([...f.memory.values()][0]).accessToken,'access.token.signature');

  const response=await f.client.authorizedGet('/api/v1/native/organizations/'+organization);
  assert.equal(response.status,200);
  const get=f.calls.at(-1);
  assert.equal(get.url,api+'/api/v1/native/organizations/'+organization);
  assert.equal(get.options.headers.Authorization,'Bearer access.token.signature');
  assert.equal(get.options.credentials,'omit');
  await f.client.logoutLocal();
  assert.equal(f.memory.size,0);
});

test('state mismatch burns transaction and prevents token exchange or replay', async () => {
  const f=fixture();
  const url=await f.client.begin();
  const expected=new URL(url).searchParams.get('state');
  assert.ok(expected);
  await assert.rejects(()=>f.client.complete(redirectUri+'?code=ok&state=wrong'),/mismatched/);
  await assert.rejects(()=>f.client.complete(redirectUri+'?code=ok&state='+expected),/No pending/);
  assert.equal(f.calls.length,0);
  assert.equal(f.memory.size,0);
});

test('strict registered callback rejects intercepted redirect, duplicate state and fragments', async () => {
  for(const make of [
    (state)=>'lisystem://evil/callback?code=ok&state='+state,
    (state)=>redirectUri+'?code=ok&state='+state+'&state='+state,
    (state)=>redirectUri+'?code=ok&state='+state+'#access_token=evil',
    (state)=>redirectUri+'?error=access_denied&state='+state,
  ]) {
    const f=fixture();
    const url=await f.client.begin();
    const state=new URL(url).searchParams.get('state');
    await assert.rejects(()=>f.client.complete(make(state)));
    assert.equal(f.calls.length,0);
  }
});

test('single-flight refresh requires rotation and does not expose refresh tokens', async () => {
  const f=fixture();
  await f.client.login();
  const before=f.calls.length;
  const [a,b]=await Promise.all([f.client.refresh(),f.client.refresh()]);
  assert.equal(a.authenticated,true);
  assert.equal(b.authenticated,true);
  assert.equal(f.getRefreshed(),1);
  assert.equal(f.calls.length,before+1);
  assert.equal(JSON.parse([...f.memory.values()][0]).refreshToken,'rotated-refresh');
});

test('missing refresh rotation clears session and rejects further authenticated requests', async () => {
  const f=fixture({reuseRefresh:true});
  await f.client.login();
  await assert.rejects(()=>f.client.refresh(),/refresh rejected/);
  assert.equal(f.memory.size,0);
  await assert.rejects(()=>f.client.authorizedGet('/api/v1/native/organizations/'+organization),/No native session/);
});

test('native access token can only be sent to the exact non-clinical API route and origin', async () => {
  const f=fixture();
  await f.client.login();
  const before=f.calls.length;
  for (const path of [
    'https://attacker.example/steal', '//attacker.example/steal',
    '/api/v1/platform/organizations', '/api/v1/native/patients/'+organization,
    '/api/v1/native/organizations/'+organization+'?next=https://evil.example',
  ]) await assert.rejects(()=>f.client.authorizedGet(path),/route/);
  assert.equal(f.calls.length,before);
});

test('weak crypto, wrong issuer, malicious token origin, and unsafe redirect are rejected', async () => {
  const weak=fixture({cryptoAdapter:{
    randomBytes: async()=>new Uint8Array(16),
    sha256: async()=>new Uint8Array(32),
  }});
  await assert.rejects(()=>weak.client.begin(),/entropy/);
  assert.equal(weak.opens.length,0);
  const base={
    issuer, discovery, clientId:'li-android', redirectUri, allowedRedirectSchemes:['lisystem:'],
    apiOrigin:api, cryptoAdapter:{randomBytes:async()=>new Uint8Array(32),sha256:async()=>new Uint8Array(32)},
    browserAdapter:{open:async()=>''},
    secureStore:{get:async()=>null,set:async()=>{},delete:async()=>{}},
    fetcher:async()=>({ok:false}),
  };
  assert.throws(()=>createNativeOidcClient({...base,discovery:{...discovery,issuer:'https://attacker.example'}}));
  assert.throws(()=>createNativeOidcClient({...base,discovery:{...discovery,token_endpoint:'https://attacker.example/token'}}));
  assert.throws(()=>createNativeOidcClient({...base,redirectUri:'http://evil.example/return'}));
  assert.throws(()=>createNativeOidcClient({...base,secureStore:null}));
});

test('untrusted token response is rejected without writing secrets', async () => {
  const f=fixture({invalidResponse:{token_type:'Bearer',access_token:'secret',refresh_token:'bad',expires_in:120}});
  await assert.rejects(()=>f.client.login(),/Untrusted OIDC token response/);
  assert.equal(f.memory.size,0);
});

test('portable native module contains no Node crypto or Buffer assumptions',()=>{
  const source=readFileSync(new URL('../src/native-client.js',import.meta.url),'utf8');
  assert.doesNotMatch(source,/node:crypto|\bBuffer\b|localStorage|sessionStorage/);
});
