# LI SYSTEM — Approved cross-platform target (2026-11-14)

Status: architecture decision; **not a claim that client applications exist**.

## Platforms and authorization
| Actor | Browser | Android | iOS | Desktop |
|---|---|---|---|---|
| Platform Super Admin | Dedicated React web console only | No privileged UI | No privileged UI | No privileged UI |
| Organization administrator | React web | React Native | React Native | React + Tauri |
| Staff | React web | React Native | React Native | React + Tauri |
| Patient/user | React web | React Native | React Native | React + Tauri |

Super Admin web-only is a product and privileged-session policy, not a security property of user-agent detection. Server-side authorization, fresh MFA, dedicated privilege boundaries, and protected platform role grants remain mandatory. No tenant or clinical access is implied by a platform grant.

## Canonical stack
- Backend: existing Laravel modular monolith, **PostgreSQL** with FORCE RLS, Redis where required, private object storage.
- Web: React, TypeScript, Vite; separate platform-admin console and role-scoped organization/patient experiences. Bootstrap is permitted.
- Android/iOS: React Native with TypeScript, Expo only after assessing required native device integrations and managed-vs-prebuild tradeoffs.
- Desktop: React + Tauri, with explicitly scoped device integration permissions and signed releases.
- All clients use the same versioned HTTPS API. A public/partner API, if needed, uses separately scoped credentials and contracts.
- Existing Laravel Blade identity UI and independent marketing website remain in place during migration.

## Repository layout — target, not present
```text
backend/                  # existing Laravel API
apps/super-admin-web/     # planned
apps/portal-web/          # planned organization staff/patient browser access
apps/mobile/              # planned React Native Android/iOS
apps/desktop/             # planned React + Tauri
packages/api-client/      # planned generated contract client
packages/contracts/       # planned OpenAPI and shared DTO types
packages/shared/          # planned safe shared TypeScript utilities
website/                  # existing marketing site; unchanged
```
Do not move existing runtime files until build/CI parity and a rollback plan are established. Shared code must not include secrets, authorization decisions, or tenant trust assumptions.

## Authentication decision gate
Current browser login uses secure server-side cookie sessions and CSRF; preserve this behavior. Mobile/desktop require a separately threat-modeled OAuth 2.0/OIDC authorization-code + PKCE flow (system browser), trusted identity provider or reviewed equivalent, scoped short-lived access credentials, rotating/revocable refresh credentials, device secure storage, logout and account-wide revocation. No tokens in localStorage, no embedded client secret, no disabling CSRF to support mobile, no trusting role claims without backend revalidation. Do not expose Super Admin privilege grants through mobile/desktop auth audiences. Document origin/CORS, cookie, deep-link and callback allowlists.

## API contract gate
Publish machine-validated OpenAPI 3.1 for /api/v1 including error envelope, pagination, request IDs, idempotency, validation, authorization scope and rate-limit behavior. Generate typed clients only from reviewed schemas. Support compatible changes; breaking changes require versioning and deprecation. Enforce tenant/record authorization on every endpoint. Third-party APIs require separate scopes, quota, audit and revocation.

## Required checks before first clinical feature
1. Record ADR for mobile identity and platform privilege separation; threat-model and test IDOR, cross-tenant, privilege escalation, revoked/expired credentials and refresh reuse.
2. Add runnable browser/mobile/desktop skeletons with reproducible locked builds, lint, typecheck, unit and integration CI; verify on real target devices.
3. Add OpenAPI schema validation, generated-client drift and cross-platform API contract tests.
4. Establish release signing, distribution, telemetry redaction, secret management, secure update strategy and accessibility/RTL testing.
5. Preserve existing PHP/PostgreSQL CI and disaster-recovery checks. No production readiness claim without deployment-specific evidence.

## Migration phases
P0: approve this decision and reconcile historical MySQL/Capacitor proposals.
P1: API specification + mobile auth ADR and tests, without changing existing browser auth.
P2: isolated Super Admin React web shell and organization portal shell.
P3: React Native Android/iOS and Tauri desktop shells with shared typed API client.
P4: clinical modules and role-specific workflows, each with safety/privacy reviews.

**Not yet implemented:** new client apps, mobile identity flow, machine-validated OpenAPI, clinical modules, app store/desktop releases.
