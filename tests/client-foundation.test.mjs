import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
test('super admin shell has no mock privileged actions', () => {
 const src=readFileSync('apps/super-admin-web/src/main.tsx','utf8');
 assert.match(src,/non-functional shell/);
 assert.doesNotMatch(src,/localStorage|mockToken|adminToken/);
});
test('platform decision preserves PostgreSQL and React Native', () => {
 const doc=readFileSync('docs/architecture/CROSS_PLATFORM_TARGET.md','utf8');
 assert.match(doc,/PostgreSQL/);
 assert.match(doc,/React Native/);
});
