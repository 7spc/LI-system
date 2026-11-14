import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { generatePkceTransaction, buildAuthorizationUrl, verifyAuthorizationResponse } from '../src/index.js';
test('PKCE uses SHA-256 S256 and unique transaction state',()=>{
 const a=generatePkceTransaction(),b=generatePkceTransaction();
 assert.notEqual(a.state,b.state);assert.notEqual(a.verifier,b.verifier);
 assert.equal(a.challenge,createHash('sha256').update(a.verifier,'ascii').digest('base64url'));
 const u=new URL(buildAuthorizationUrl({issuerAuthorizationEndpoint:'https://id.example.test/authorize',clientId:'public-native',redirectUri:'http://127.0.0.1:43123/callback',transaction:a}));
 assert.equal(u.searchParams.get('code_challenge_method'),'S256');
 assert.equal(u.searchParams.get('response_type'),'code');
 assert.equal(u.searchParams.get('nonce'),a.nonce);
});
test('rejects insecure identity endpoints and remote HTTP redirects',()=>{
 const transaction=generatePkceTransaction();
 const base={clientId:'native',redirectUri:'http://127.0.0.1:1234/callback',transaction};
 assert.throws(()=>buildAuthorizationUrl({...base,issuerAuthorizationEndpoint:'http://id.example/authorize'}));
 assert.throws(()=>buildAuthorizationUrl({...base,issuerAuthorizationEndpoint:'https://id.example/authorize',redirectUri:'http://evil.example/callback'}));
});
test('rejects CSRF state mismatch and provider error',()=>{
 assert.throws(()=>verifyAuthorizationResponse({expectedState:'a',returnedState:'b',code:'x'}));
 assert.throws(()=>verifyAuthorizationResponse({expectedState:'a',returnedState:'a',error:'access_denied'}));
 assert.equal(verifyAuthorizationResponse({expectedState:'a',returnedState:'a',code:'one-time'}),'one-time');
});
