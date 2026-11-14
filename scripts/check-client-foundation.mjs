import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
const required = ['apps/super-admin-web/package.json','apps/super-admin-web/src/main.tsx','apps/portal-web/README.md','apps/mobile/README.md','apps/desktop/README.md','packages/contracts/openapi.yaml','docs/architecture/CROSS_PLATFORM_TARGET.md'];
for (const path of required) {
  if (!existsSync(resolve(path))) throw new Error('Missing required foundation file: ' + path);
}
const contract = readFileSync('packages/contracts/openapi.yaml','utf8');
if (!contract.startsWith('openapi: 3.1.0')) throw new Error('OpenAPI version mismatch');
if (!contract.includes('/auth/me:')) throw new Error('Missing existing identity endpoint');
console.log('Client foundation structure: PASS (not runtime/API validation)');
