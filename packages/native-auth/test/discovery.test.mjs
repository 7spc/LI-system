import test from 'node:test';
import assert from 'node:assert/strict';
import { validateOidcDiscovery } from '../src/discovery.js';
const issuer='https://identity.example.test/realms/li';
const valid={issuer,authorization_endpoint:issuer+'/protocol/openid-connect/auth',token_endpoint:issuer+'/protocol/openid-connect/token',jwks_uri:issuer+'/protocol/openid-connect/certs',response_types_supported:['code'],code_challenge_methods_supported:['S256']};
test('accepts matching issuer and PKCE S256 metadata',()=>{
 const d=validateOidcDiscovery(valid,{issuer});
 assert.equal(d.issuer,issuer);
 assert.equal(d.authorizationEndpoint,valid.authorization_endpoint);
});
test('fails closed on issuer mismatch, insecure endpoint and missing PKCE',()=>{
 assert.throws(()=>validateOidcDiscovery({...valid,issuer:'https://attacker.example'},{issuer}));
 assert.throws(()=>validateOidcDiscovery({...valid,jwks_uri:'http://identity.example/certs'},{issuer}));
 assert.throws(()=>validateOidcDiscovery({...valid,code_challenge_methods_supported:['plain']},{issuer}));
 assert.throws(()=>validateOidcDiscovery({...valid,authorization_endpoint:'https://attacker.example/auth'},{issuer,allowedAuthorizationOrigin:'https://identity.example.test'}));
});
