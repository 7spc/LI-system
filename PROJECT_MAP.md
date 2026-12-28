# LI-system — Living Project Map

## V44.2 · [Combined verification](docs/architecture/LOCAL_V44_2.md) · Local coverage and outstanding acceptance cases

## V44.1 · [Local execution record](docs/architecture/LOCAL_V44_1.md) · Synthetic data only · Partial coverage

## V44 · [Requirements and acceptance register](docs/architecture/AUDIT_V44.md) · Local only · NOT RUN

## V43 · [Local operations](docs/architecture/CONTROL_V43.md) · Local only · NOT RUN

## V42 · [Integration review](docs/architecture/INTEGRATION_V42.md) · Local only · NOT RUN

## V41 · [Cross-module review](docs/architecture/AUDIT_V41.md) · Local only · NOT RUN

## V40 · [LI Care and report localisation](docs/architecture/CARE_V40.md) · Local only · NOT RUN

## V39 · [Web design and English navigation](docs/architecture/DESIGN_V39.md) · Local only · NOT RUN

## V38 · [Laboratory workspace](docs/architecture/WORKSPACE_V38.md) · Local only · NOT RUN

## V37 · [Laboratory notification and task centre](docs/architecture/HUB_V37.md) · Local only · NOT RUN

## V36 · [Employee portal](docs/architecture/EMPLOYEE_V36.md) · Local only · NOT RUN

## V35 · [Laboratory HR](docs/architecture/HR_V35.md) · Local only · NOT RUN

## V34 · [Administrative documents](docs/architecture/DOCUMENTS_V34.md) · Local only · NOT RUN

## V33 · [Laboratory quality desk](docs/architecture/QUALITY_V33.md) · Local only · NOT RUN

## V32 · [Manager analytics](docs/architecture/INSIGHTS_V32.md) · Local only · NOT RUN

## V31 · [Stock and finance](docs/architecture/FINANCE_V31.md) · Local only · NOT RUN

## V30 · [Assay-linked inventory](docs/architecture/STOCK_V30.md) · Local only · NOT RUN

## V29 · [Compound assay templates](docs/architecture/PANELS_V29.md) · Local only · NOT RUN

## V28.9 · [Laboratory catalogue](docs/architecture/CATALOGUE_V28_9.md) · Local only · NOT RUN

## V28.8 · [Specimen settings](docs/architecture/SPECIMENS_V28_8.md) · Local only · NOT RUN

## V28.7 · [Manual specimen allocation](docs/architecture/SPECIMENS_V28_7.md) · Local only · NOT RUN

## V28.6 · Sample and report checks

[Result lifecycle](docs/architecture/RESULTS_V28_6.md). Local only. NOT RUN.

## V28.5 · Patient access

[Sessions and reports](docs/architecture/PATIENT_V28_5.md). Local only. NOT RUN.

## V28.4 · Patient services

[Booking and health separation](docs/architecture/PATIENT_V28_4.md). Local only. NOT RUN.

## 2026-12-26 · V28.3 reception commands

[Reception dispatch](docs/architecture/RECEPTION_V28_3.md). Local only. Execution NOT RUN.

## 2026-12-26 · V28.2 services and startup guard

[Local service boundaries](docs/architecture/SERVICES_V28_2.md). Six separately injected handlers and a shared runtime boundary. PostgreSQL startup now checks the application role and 20 LIS tables. Execution NOT RUN. Local fixtures and approval gates remain.

## 2026-12-26 · V28.1 local workspace separation

[Workspace split](docs/architecture/WORKSPACE_V28_1.md). Training now requires its own query mode. The reception view and Android booking directory share domain services. Existing release gates remain. Smoke checks updated, NOT RUN.

## 2026-12-26 · V28 local development update

This update supersedes earlier local packaging status. V20–V28 remain development-only. S0 and ADR 0002 approvals are not established. No production or clinical release. Tests NOT RUN by owner request.

| Version | Scope | Reference |
|---|---|---|
| V20 | Registry and consent | [Notes](docs/architecture/PATIENT_REGISTRY_V20.md) |
| V21 | Intakes, samples and payments | [Notes](docs/architecture/INTAKE_V21.md) |
| V22 | Sections and result versions | [Notes](docs/architecture/RESULTS_V22.md) |
| V23 | Review and report snapshots | [Notes](docs/architecture/REPORTS_V23.md) |
| V24 | Stock and operating ledger | [Notes](docs/architecture/OPERATIONS_V24.md) |
| V25 | Patient web bookings | [Notes](docs/architecture/PATIENT_V25.md) |
| V26 | Android source and local pairing | [Notes](docs/architecture/MOBILE_V26.md) |
| V27 | Optional cloud alerts and build helper | [Notes](docs/architecture/FCM_V27.md) |
| V28 | Laravel LIS migrations and shared registry | [Notes](docs/architecture/FOUNDATION_V28.md) |

The local runner installs the LIS migration path after subscription bootstrap. Preserve the V27 database and app key. Android APK, Firebase delivery, restore and tenant tests remain unverified. Next work includes entitlement enforcement, clinical contracts and migration away from fixture dependencies. Earlier entries below are historical.

Last updated: 2026-12-01 (Stage 3 draft PR #53; Stage 4 planning only). Current branch includes staged non-clinical web/IAM hardening, test-only recovery rehearsals and unexecuted regression source. Historical evidence below refers to earlier revisions. See [Stage 3 readiness register](docs/architecture/STAGE3_H7_READINESS_REGISTER.md) for current release blockers. No production deployment or clinical certification.

Current sole-owner recovery status: [policy and outstanding rehearsal](docs/architecture/STAGE3_SOLE_OWNER_RECOVERY_DRILL.md).

## 2026-12-08 — Mobile Postmark Sandbox verification handoff

[Manual Sandbox workflow](.github/workflows/laboratory-postmark-sandbox.yml)
and [runbook](docs/architecture/LABORATORY_SANDBOX_GITHUB_RUNBOOK.md) for
a pinned laboratory release candidate. No automatic provider, deploy or
feature action.

## 2026-12-09 — Read-only Postmark preflight

A [manual, protected preflight](.github/workflows/laboratory-postmark-preflight.yml) and
[runbook](docs/architecture/LABORATORY_SANDBOX_GITHUB_RUNBOOK.md) distinguish
credential, Sandbox identity and outbound webhook failures without sending mail.
Offline checks only; provider result pending. No change to #65 or app runtime.

## 2026-12-09 — Render/Neon synthetic preview packaging

[Operator proposal](docs/operations/RENDER_NEON_SYNTHETIC_PREVIEW.md) and
[isolated build check](.github/workflows/staging-preview-image.yml).
No provider action, runtime feature enablement, email, or deployment.

## 2026-12-09 — Functionality before design

[Current functional sequence and official release gates](docs/operations/OFFICIAL_RELEASE_GATES.md).
The first workspace slice is local/testing only and uses existing tenant permissions.
No production enablement, new grants, emails, or migration.
A separate default-off follow-up builds the personal lab chooser. Its staged
database routine has no runtime grant outside the isolated test fixture.

## 2026-12-09 — Scoped laboratory workspace code ownership

This ownership proposal adds the existing write collaborator Hercule0 alongside 7spc on the 15 exact paths in the laboratory chooser change (#73). It does not add a wildcard or change permissions, branch rules, protection environments, or application behavior. Ownership takes effect only upon merge to `main`; recheck any subsequent chooser approval against the effective rules. Revert the ownership entries and this note together if needed.

## 2026-12-10 — Shared LI-System code ownership

This standalone policy proposal adds the existing write collaborator
`@Hercule0` alongside `@7spc` on the catch-all and all explicit ownership
rules. It does not change account roles, branch protection, required reviews
or environments. Ownership takes effect only after approved merge to main.
The author may not approve their own pull request.

## 2026-12-10 — Carbon security maintenance

Update only the locked nesbot/carbon package to 3.15.2 (upstream tag
43b160763c066ffa86450b215fde6253e5c866b1). Package runtime requirements and
all other versions are unchanged. The standard Composer validation,
dependency audit and application tests are required; no audit exceptions.

## 2026-12-13 — Follow-up dependency security maintenance

Refresh Laravel on 12.x, Guzzle on 7.x, PSR-7 and Promises on 2.x,
and CommonMark on 2.x in the Composer lock. Promises is updated to meet
the patched Guzzle requirement. No framework major, application code,
workflow or audit exceptions. Verify installation, audit and regression
tests on the exact PR revision.

## 2026-12-16 — Composer audit follow-up

Pin `vlucas/phpdotenv` to 5.8.1 in `backend/composer.lock`. The
current Composer audit flagged the previously locked 5.8.0. No other
locked package, dependency constraint, workflow, or application source
changes in this follow-up. Verify clean install, Composer validation and
audit, and required checks on the updated PR head before merge.
No deployment or runtime feature change.

## 0. Mandatory agent operating protocol
Read this map, `AGENTS.md`, `FEATURE_CHECKLIST.md` and relevant contracts before work. Inspect actual code, migrations, tests and current remote commit. Update this map with every meaningful change; never infer implementation from historical planning documents. Report PASS/FAIL/BLOCKED/NOT RUN honestly and preserve privacy. Keep changes on reviewable branches and require applicable checks/review before merge.

## 1. Canonical implementation
| Area | Paths | Status |
|---|---|---|
| Runtime and locked dependencies | `backend/composer.json`, `backend/composer.lock`, `backend/config/`, `backend/bootstrap/` | Implemented; local install/boot/static checks |
| Identity/session/MFA | `backend/app/Models/User.php`, `backend/app/Http/Controllers/AuthController.php`, `backend/app/Services/Mfa.php`, `backend/app/Http/Middleware/` | Implemented; HTTP and real DB regressions |
| Tenant administration | `backend/app/Services/Provisioning.php`, `TenantAccess.php`, `IdentityLock.php`, `backend/app/Domain/Iam/OrganizationPermissionGate.php` | Lab provisioning, initial admin, staff invitations and revocation; no clinical grants |
| Schema and RLS | `backend/database/migrations/`, `scripts/database/grant_runtime.sql` | Actual schema migrations + FORCE RLS + composite role FK; separate owner/runtime tested |
| Audit and notifications | `backend/app/Services/Audit.php`, `backend/routes/console.php` | Append-only runtime audit; encrypted durable outbox/recovery requests; workers need deployment supervision |
| Account UI | `backend/resources/views/identity.blade.php`, `backend/public/identity/` | Arabic RTL Bootstrap login, recovery, invitation and MFA client |
| Tests and CI | `backend/tests/`, `backend/phpunit.xml`, `backend/phpstan.neon`, `.github/workflows/application-foundation.yml` | Real application tests, static analysis and disposable recovery drill |
| Recovery drill | `scripts/reliability/pitr_drill.py` | Physical backup + WAL + point recovery + RLS preservation locally tested; production not configured |
| Marketing website | `website/`, `.github/workflows/website-static.yml` | Preserved unchanged; owner-managed external hosting |

| New manager setup pilot | `backend/app/Domain/Registration/NewManagerSetupRedemption.php`, `backend/resources/views/laboratory-manager-setup.blade.php` | Private one-use setup receipt; separate server-side continuation, disabled by default, no account or entitlement |

| New manager credentials pilot | `backend/app/Domain/Registration/NewManagerEnrollment.php`, `backend/resources/views/laboratory-manager-credentials.blade.php` | Guest-only credentials and live TOTP verified into private draft; no account, lab role or subscription starts |

| New manager activation pilot | `backend/app/Domain/Registration/NewManagerActivation.php`, `backend/resources/views/laboratory-manager-activation.blade.php` | One atomic synthetic account, tenant role and subscription receipt; runtime activation grant absent by default |

| Existing-manager second laboratory pilot | `backend/app/Domain/Registration/ExistingManagerActivation.php` | Fresh TOTP and first-lab authorization; second tenant and start receipt atomic; no first-lab mutation or live grant |

| Populated pilot restore | `tests/verification/laboratory-approval/rehearse.py --restore` | Logical recovery into an independent synthetic PostgreSQL cluster, with scoped fresh sign-in; not production DR |

| Laboratory pilot browser rehearsal | `backend/tests/browser/laboratory-pilot.cjs` and `tests/verification/laboratory-approval/rehearse.py --browser` | Real Laravel browser transitions in two isolated contexts; synthetic in-memory mail only |

| Postmark Sandbox rehearsal | `tests/verification/laboratory-approval/postmark-sandbox.py` | Optional one-message blackhole proof, no Live server or production transport |

## 2. Operational contracts
`backend/docs/FOUNDATION.md` is the current setup/API/security/runbook entry point. PostgreSQL is authoritative; old MySQL proposals do not describe the implementation. Credentials, clinical data and private infrastructure addresses must never enter this map.

Separate migration/operator credentials from `li_app`; runtime may not own schema, bypass RLS, grant platform roles, or mutate/read audit events. Privileged operations revalidate identity under transaction locks. Invitation tokens bind the intended email, tenant, role, current inviter authority and expiry; acceptance is single-use. A platform administrator has no implicit tenant or clinical permissions.

## 3. Verified scope and remaining work
See `docs/quality/TEST_EVIDENCE.md` for actual commands/results, review scope and environment. A synthetic restore is not production disaster recovery. Repository CI is not branch protection.

Remaining deployment gates: selected infrastructure credentials, verified HTTPS/PostgreSQL TLS, SMTP and workers, immutable encrypted offsite backups/WAL retention, monitoring/alerts, measured production restore and fenced failover, branch protection/CODEOWNERS enforcement (private-repository plan restriction previously observed), and responsible human release approvals.

Remaining product work: patient registry, test catalog, orders/specimens, results/approvals, clinical audit/export workflows, billing and cross-platform release packaging. These are not completed by the foundation. Passkeys, reviewed full-factor-loss/ownership recovery, extra organization-admin delegation and clinical permissions require separate work; unsafe generic overrides are not exposed.

## 4. Progress log
- Earlier merged work established architecture, quality contracts, synthetic database isolation prototypes, tenant transaction helpers and Laravel bootstrap.
- PR #23 added an initial permission gate. Real PostgreSQL testing in the foundation change exposed and fixed untyped nullable SQL parameters in that gate.
- PR #24 added the Arabic marketing website. PR #27 removed GitHub Pages deployment and closed Cloudflare PR #26 at owner request; website files/static validation remain unchanged.
- 2026-11-13: implemented the identity/tenant application foundation, locked dependencies, actual IAM schema isolation, account UI, asynchronous recovery/invitation delivery, audit failure handling, and independent security review fixes. Review caught login/reset rehash race, audit-before-session ordering, recovery email enumeration, stale identity authorization during concurrent revocation, and logout audit-outage handling; regression tests cover these fixes. No production configuration was modified.

## 5. Cross-platform direction (decision only)
- [ADR 0002](docs/decisions/0002-cross-platform-api-first.md) and [target architecture](docs/architecture/CROSS_PLATFORM_TARGET.md) define web-only Super Admin, web/mobile/desktop organization roles, React Native Android/iOS, Tauri desktop, shared Laravel API and PostgreSQL.
- This is documentation and migration planning only: no new client application, native authentication, OpenAPI implementation or clinical workflow is claimed.
- Historical MySQL/Capacitor proposals are superseded for future work; preserve existing browser session/CSRF security until a reviewed native identity flow is delivered.

## 6. Client scaffold progress (2026-11-14, PR #29)
- Added isolated React web Super Admin and portal starter screens, Expo React Native mobile starter, and Tauri desktop starter. These are non-clinical shells only.
- Added preliminary OpenAPI 3.1 documentation, workspace placeholders, basic Node structure tests and a client foundation GitHub workflow.
- Pending: reproducible dependency lockfiles, full client builds, signed Tauri/mobile release verification, API request/response schema reconciliation, native OAuth/OIDC PKCE implementation, role-specific dashboards, end-to-end security tests and clinical workflows.
- CI checks were queued at authoring time; do not mark PASS until verified. No deployment or merge is implied.

## 7. Browser API client security increment (PR #30)
- Added a browser-only, same-origin API client for the existing CSRF, identity and logout endpoints; it retains server-managed cookie sessions and does not implement native login.
- Added browser client unit tests and CI integration. The separate native identity security gate documents OAuth/OIDC PKCE, secure storage, server-side token validation, MFA and revocation requirements.
- Pending: selected OIDC provider, native token endpoints/validation, client integration, full OpenAPI schemas and cross-platform security integration tests. Do not enable clinical use based on these changes.

## 8. OIDC PKCE reference utilities (proposed PR #31)
- Added a Node-side testable PKCE S256 authorization transaction reference and unit tests; wired the suite into client CI.
- This is **not** a native React Native/Tauri adapter or Laravel token verifier. No issuer/provider selected, no secure native credential storage, and no native login enabled.
- See docs/security/OIDC_PROVIDER_INTEGRATION.md for explicit fail-closed integration and device-testing requirements.

## 9. Keycloak native identity decision (ADR 0003)
- Adopt dedicated self-hosted Keycloak OIDC for future React Native and Tauri sign-in; preserve existing Laravel browser session/CSRF/MFA and Super Admin web boundaries.
- Architecture and deployment checklist only. Keycloak is not deployed, realm clients are not configured, Laravel JWT verification and native secure-storage adapters are not implemented.
- Implementation gates and threat tests: docs/decisions/0003-keycloak-native-identity.md and infra/keycloak/README.md.

## 10. Keycloak staging configuration (proposed PR #33)
- Added staging-only Compose template for Keycloak and isolated PostgreSQL identity database, secret variable template, and deployment checklist.
- No public ports, actual secrets, running environment, configured realm, Laravel token verification or native sign-in. Image versions must be pinned and ingress/TLS configured before staging use.
- Production deployment, native authentication and clinical access remain blocked on security validation.

## 11. OIDC discovery metadata validation (proposed PR #34)
- Added a provider metadata validator for exact HTTPS issuer, secure endpoints, Authorization Code and PKCE S256 support, with rejection tests.
- This is not token verification, token exchange, a platform-native PKCE adapter or a live authentication flow. No Laravel authorization behavior changes.

## 12. Laravel OIDC verifier prototype (proposed PR #35)
- Added isolated RS256/JWKS signature and claim verification prototype under backend/app/Security. No bearer route/middleware is enabled.
- This prototype requires cryptographic test vectors, security review and provider integration before use. See docs/security/LARAVEL_OIDC_TOKEN_GATE.md. Native login and deployment remain incomplete.

- PR #35 follow-up: fixed RSA SPKI DER construction and added generated-key positive/negative signature and claim tests in application CI; no production bearer endpoints enabled. Await independent security review and CI.

- Added unactivated fixed-HTTPS JWKS fetch boundary; see security gate for SSRF, caching, audited JOSE, and deployment prerequisites.

- OIDC adversarial regression branch adds negative claim tests for empty subject, incorrect audience and issuer, future issued/not-before timestamps, and malformed expiry. No API token authentication is enabled.

- Added inactive `KeycloakTrustPolicy` for configured HTTPS realm, API audience, and same-realm JWKS path validation, with CI negative tests. This is configuration validation only; audited JOSE verification, DNS/egress SSRF controls, identity mapping, and tenant-aware bearer authorization remain prerequisites.

## 13. Keycloak realm path hardening (review pending)
- Reject encoded, traversal, trailing-slash and ambiguous realm paths in the inactive Keycloak trust policy; retain explicitly prefixed realm deployments.
- Add negative smoke tests. No native bearer middleware, identity mapping, clinical access or production deployment is enabled. CI/review results must be verified before merge.

## 14. Inactive OIDC RSA JWK bounds (review pending)
- Prototype verifier now limits trusted JWKS to 32 keys, RSA modulus to 2048–8192 bits, rejects invalid/even/trivial exponents and signing-only key operations; negative tests added.
- No token middleware or bearer endpoint activated. This is not a substitute for an audited JOSE library, provider binding, tenant mapping, DNS/egress restrictions, or independent security review.

## 15. Native Authorization header transport boundary (review pending)
- Added an inactive strict bearer-header parser and CI negative tests for malformed syntax, CRLF, duplicate credentials, invalid JWT segment counts, and oversized inputs.
- No bearer routes, identity mapping or tenant authorization are activated. Audited JOSE integration and full authentication E2E tests remain blocked.

## 16. Inactive OIDC token time/JSON hardening (review pending)
- Prototype RS256 verifier now rejects tokens with lifetime over 3600 seconds, issued-at more than 3600 seconds old, issued-at after expiry, and not-before after expiry. Malformed JWT JSON fails closed with a DomainException; negative smoke tests cover these cases.
- These are provisional token-lifetime policy limits; review against configured Keycloak token TTL before activation. No bearer middleware, identity mapping, tenant authorization or native routes are enabled. Replace custom JOSE implementation with an audited library before production.

## 17. Inactive Keycloak OIDC subject-to-local-user mapping (review pending)
- Adds owner-controlled global `oidc_subject_links` table, unique issuer+subject and issuer+user, local security-version binding and revocation timestamp. Runtime `li_app` may SELECT, but cannot INSERT/UPDATE/DELETE the link mappings.
- `OidcLocalIdentityResolver` checks server-trusted JWKS and signature/issuer/audience, then resolves only active local users with unrevoked links and matching security versions. Platform Super Admin accounts cannot use this native identity path; token-supplied roles, tenant IDs and emails grant no access.
- Real PostgreSQL regression tests cover positive resolution, no automatic provisioning, revocation, suspended users, stale security versions, issuer/audience mismatches, native Super Admin denial and restricted role write attempts.
- This is an **inactive prototype**. There is no native bearer middleware, API route or tenant access grant. Owner-controlled link enrollment, audited JOSE, JWKS cache/egress, token lifecycle and per-operation revocation-safe tenant authorization are required before activation.

## 18. Atomic offline OIDC subject-link revocation (review pending)
- Added an owner-only, non-exposed `OidcSubjectLinkRevocation` service: rechecks active platform Super Admin operator status, locks linked user before link, revokes the mapping, increments local `security_version` for session invalidation, and inserts a redacted audit event in one transaction. This is an internal primitive only: a real authenticated/dual-control operator workflow is not implemented.
- Fixed prior OIDC negative tests that accidentally targeted an unlinked subject; newly added tests cover real linked-subject revocation, local sessions, duplicate revocation, stale operator, non-platform operator, and forbidden runtime updates.
- No production native bearer endpoint or token authorization enabled. Remaining release gates: reviewed JOSE dependency with lockfile, Keycloak PKCE login, verified link enrollment/recovery, audited operator approval, JWKS cache/egress controls, per-tenant revocation-safe authorization, and end-to-end mobile/desktop tests.

## 19. Maintained JWT cryptographic verifier migration (review pending)
- Replaced handwritten RSA/SPKI/ASN.1 signature verifier with pinned `firebase/php-jwt` v7.2.1 (BSD-3-Clause, locked upstream SHA) for RSA key parsing, RS256 signature and algorithm binding, and standard JWT timestamp checks. Composer lockfile and application CI audit are updated.
- Existing server-controlled HTTPS issuer/JWKS and strict RSA key/claims limits remain; added signed hostile JOSE header, duplicate key, private JWK, non-canonical modulus/exponent and malformed-JSON regression cases. No new route, tenant permission, ID token acceptance or browser-auth behavior is enabled.
- This maintained package is **not evidence of a formal independent security audit**, and the Keycloak access-token profile still needs explicit token-type/client/`azp` binding, verified subject enrollment, JWKS caching/key rotation and egress restrictions, MFA/revocation-safe tenant authorization and native end-to-end tests before activation.

## 20. Inactive Keycloak native client and access-token profile binding (review pending)
- Added a server-owned, exact native client allowlist to `KeycloakTrustPolicy` (`LI_KEYCLOAK_NATIVE_CLIENT_IDS`). Defaults empty and denies all native identity resolution before JWKS network access.
- `KeycloakNativeTokenProfile` validates signed Keycloak payload token type (`typ=Bearer`), approved `azp` client, bounded `jti`, and optional matching `client_id` before local subject mapping. Hostile/missing token claims and unsafe allowlists have negative tests.
- No native API bearer route, OAuth callback handler, browser auth change, new permission or Keycloak deployment. Actual client IDs and token mapping need validation with a pinned staging realm, PKCE system-browser adapters, JWKS cache/egress, MFA and tenant authorization gates before enabling access.

## 21. Inactive native Keycloak-to-Laravel tenant authorization bridge (review pending)
- Added `VerifiedNativeIdentity` to retain the exact previously verified local user, trusted issuer, opaque subject and owner-controlled link ID without treating this value as a tenant grant. Existing `OidcLocalIdentityResolver::resolve()` API is preserved.
- Added internal-only `NativeTenantAccess` service that accepts the original signed token, validates via the existing trusted resolver, then invokes `TenantAccess::run()` on the restricted PostgreSQL role and FORCE-RLS transaction. Before executing any application callback, it checks the link ID/issuer/subject/user/security_version/revoked_at again and excludes active platform Super Admin grants. Tenant permissions are always derived from local memberships, roles and module status.
- Real PostgreSQL tests exercise tenant A/B separation, hostile forged role/tenant claims, nonexistent clinical permissions, suspended members, disabled module, link revocation, and changed platform role. No HTTP bearer route, Keycloak deployment, MFA assurance flow, or clinical resource endpoint is enabled. JWKS egress/cache, approved link enrollment, PKCE, token revocation/refresh and native E2E security review remain gates.

## 22. Disabled-by-default native bearer HTTP metadata pilot (review pending)
- Added `GET /api/v1/native/organizations/{organization}` outside browser session routes, under explicit `LI_NATIVE_API_ENABLED=false` default feature gate, `SafeRuntime` and IP rate limiting. Only organization metadata can be returned after strict bearer parsing, Keycloak issuer/audience/native-client verification, signed MFA `acr`/`amr` checks, exact local subject link, row-lock identity revalidation and existing tenant permissions/FORCE RLS.
- HTTP test cases cover feature flag 404, missing MFA configuration 503, cookie-only authentication denial, invalid/forged tokens, missing signed MFA, authorized tenant metadata read, cross-tenant denial and live subject-link revocation. No native app login and no patient/clinical API is enabled.
- **Remain disabled in deployments** until live Keycloak staging, separately reviewed enforced MFA ACR/AMR mapping, JWKS egress/DNS restrictions/cache/key rollover, verified subject-link enrollment, PKCE platform adapters, secure device token storage and refresh/revocation, and independent release review.

## 23. Native JWKS egress pin, bounded stream and cache (review pending)
- Native HTTP pilot now additionally requires an explicitly reviewed public IPv4 pin matching a trusted Keycloak HTTPS JWKS hostname; rejects missing/private/link-local pins before network use. Guzzle cURL `CURLOPT_RESOLVE` pins the outbound address with TLS hostname verification and redirects/proxies disabled. This is not a replacement for an external egress firewall.
- JWKS response parsing streams at most 64 KiB + one byte and enforces bounded JSON key set. 60-second shared database cache with lock limits request traffic and refresh stampedes; network or refresh failures fail closed rather than accept expired keys.
- New PostgreSQL/HTTP tests cover one fetch across multiple native requests, invalid destination pin, redirection and oversized payload rejection. No real Keycloak staging, DNS/egress policy, PKCE device app, verified link onboarding, complete token revocation or clinical permission is enabled. Native API flag remains off by default.

## 24. Portable native PKCE transaction, refresh and API-scoped client (review pending)
- Added runtime-independent `@li/native-auth/native-client` module alongside Node-only reference. It uses injected native crypto (CSPRNG/SHA256), system browser, exact callback, secure OS credential storage and platform TLS fetch; performs one-time PKCE S256/state/nonce, bounded authorization-code exchange, rotating refresh-token checks/single-flight, and clears failed sessions.
- `authorizedGet` only permits the existing disabled non-clinical native organization metadata API on the preconfigured HTTPS backend; arbitrary origins, platform admin and clinical routes are rejected before any bearer token is sent. CI synthetic tests cover redirect manipulation, state replay, malformed token response, unsafe crypto, storage requirements and refresh reuse.
- This is a **portable core tested with injected synthetic adapters**, not deployed Expo/Tauri login. No production OS secure-store/browser/crypto adapters, verified app links/loopback callbacks, live Keycloak, device release tests or server logout/device revocation exist. Native HTTP flag remains off pending those gates.


## 25. Unified platform foundation direction (2026-11-24, review pending)
- [ADR 0004](docs/decisions/0004-unified-platform-foundation.md) records owner-directed unified web, unadvertised privileged login, patient-only mobile, independent systems, shared subscriptions, delegated accounts, central audit and Iraqi geographic indexing requirements. Supersedes older client-surface direction for future implementation only.
- No runtime, schema, deployment or CI changes. Existing clients and security boundaries remain intact. Tests NOT RUN; independent review pending. Next increment: geographic reference data and measured indexing with additive migrations and RLS regression tests.


## Geographic schema increment (BR-018–024)
- Additive PostgreSQL migration `backend/database/migrations/2026_11_24_000001_create_geographical_foundation.php`: four reference tables, nullable system location, composite hierarchy FKs/checks and candidate indexes. Existing FORCE RLS unchanged.
- `scripts/database/grant_runtime.sql`: reference SELECT only. `backend/tests/Feature/GeographyTest.php`: synthetic integrity, isolation, privilege and index existence checks.
- Official Iraqi catalog, provenance verification, representative EXPLAIN ANALYZE performance evidence, migration lock rehearsal and designated review remain pending. No patient geography, directory endpoint or production deployment. CI NOT RUN at authoring; forward-only recovery requires reviewed backup/restore. Apply grants after migration.

- Stage 3 increment A (ADR 0004): additive static Arabic RTL unified landing at `apps/web/index.html`, `styles.css`, `README.md`, listing laboratory/pharmacy/doctor services, shared disabled login/registration and patient-only mobile notice. No forms, privileged route links or backend integration. Legacy surfaces unchanged; independent of unmerged geography PR 52. Four equivalent static assertions against fetched HTML/CSS passed; Node runner, new CI, browser and independent review pending. Next: reviewed server-side identity realm separation before real login/registration. No production changes; revert additive files to roll back.

- Stage 3 increment B (ADR 0004): `WebLoginRealm`, `RequireWebRealm`, `AuthController`, `SessionIdentity`, routes and `foundation.php` implement staged logical web realm separation behind `LI_WEB_REALM_SEPARATION_ENABLED=false`. Existing session/MFA/CSRF/rate limits reused; route realm server-selected, session cleared on login, protected requests revalidate role and realm, business endpoints scoped. Seven PHPUnit regressions added; actual PostgreSQL/CI/PHPStan/browser results for this increment pending. Public controls remain disabled; shared recovery, platform UI, lifecycle concurrency review, coordinated cutover and designated independent security approval pending. No DB, RLS, grant, deployment or dependency change.


## Unified web increment C — separate platform sign-in (2026-11-25)
- Added unadvertised `/platform/sign-in` route, disabled unless the existing realm flag is enabled, with noindex response and local Arabic view/client; existing CSRF, realm authorization, MFA and session endpoints reused. No public navigation, registration, or platform invitation controls added. POST forms prevent credential query strings without JavaScript. No schema/dependency/deployment changes; legacy public identity remains unchanged. Added FoundationTest route and presentation regression. Tests NOT RUN; CI budget exhausted per owner, independent security/browser review and recovery/cutover remain required. Keep realm flag false. Rollback by reverting increment; no data migration.


## Super Admin dashboard shell (2026-11-25)
- Added Arabic RTL dashboard view and CSS, unadvertised /platform/dashboard route behind existing identity, platform realm, MFA and disabled-by-default realm flag. Linked from platform sign-in account panel. No live metrics, privileged data queries or mutation controls. Added HTTP access boundary tests; NOT RUN, independent review pending. No schema/dependency changes. Revert additive increment to roll back; keep feature flag off.
- Subscription tiers, quotas, commercial search rank and recommendation requirements recorded in docs/architecture/SUBSCRIPTION_RANKING_REQUIREMENTS.md; numerical terms and engine remain pending.

## Stage 3 increment D — public Laravel landing (2026-11-25)
- ADR 0004 BR-001/002, BR-025–028 partial. GET / serves fixed Arabic RTL landing at backend/resources/views/landing.blade.php and local backend/public/landing/styles.css. Retained apps/web preview with source parity test. No public privileged/legacy links, credential collection or registration; both account controls disabled. Existing identity/invitation/recovery/API and separate website preserved.
- Impact checklist: docs/architecture/STAGE3_LANDING_IMPACT.md; threat model, traceability, evidence, setup and preview docs updated. HTTP and browser regressions added. NOT RUN; CI budget exhausted as reported by owner. No new schema, DB grants, dependencies, production changes or release approval. Revert additive commit for rollback.
- Dependency correction: dashboard shell is preliminary stage 8 work only; no live platform directory/analytics, subscription or audit reads until stages 4–7 are implemented and reviewed. Stage 3 still requires realm-aware compatible login/recovery cutover and independent verification. Geography PR #52 remains unverified.

## Stage 3 increment E1 — pre-cutover account form hardening
- Existing identity and platform sign-in forms now explicitly POST to fixed same-origin endpoints, include CSRF, start disabled and enable only after JS submit handler is installed; noscript notice and invitation token/organization checks. No new routes or API/schema/role changes. HTTP markup and no-JS browser cases added; existing browser flow retained. See docs/architecture/STAGE3_AUTH_IMPACT.md. NOT RUN; realm and landing login remain disabled, independent S0 review and recovery cutover pending. No merge/deployment.

## Stage 3 E2a — shared password recovery eligibility
- Existing reset transaction now rejects missing/inactive identities under user row lock, matches active-only delivery eligibility and clears unfinished MFA enrollment on successful reset without removing confirmed MFA or recovery codes. Existing broker, generic error, security-version/session revocation and audit preserved. Two HTTP regression cases added. No new schema, grants, routes or dependencies. Shared recovery and legacy links retained pending realm-binding/cutover approval. Impact: docs/architecture/STAGE3_RECOVERY_IMPACT.md. NOT RUN; realm/public login off; no merge/deploy.

## Stage 3 E2b — recovery realm design (proposed)
- Added docs/architecture/STAGE3_RECOVERY_REALM_DESIGN.md: server-selected realm, token identity/version binding, worker eligibility, shared abuse budgets, legacy queue/token cutover, rollback and negative/concurrency acceptance plan. No runtime/schema changes; implementation and activation blocked on IAM/security review, operator recovery policy and lifecycle approval. Tests NOT RUN. Existing E2a recovery retained; no merge/deploy.

## Stage 3 E2c1 — inactive scoped recovery storage
- Product owner approved proposed recovery policy 2026-11-25; security/S0 approval remains open. Added additive PostgreSQL scoped_recovery_tokens migration with user/realm key, FK, security version, hash field, bounded lifetime and expiry index; no runtime grants, endpoints, token issuance/redemption or legacy changes. Added two schema/privilege test cases. Impact: docs/architecture/STAGE3_RECOVERY_SCHEMA_IMPACT.md. Tests NOT RUN; migration not applied; no activation/merge/deploy. Backend lifecycle and independent review pending.

## E2c2a — test-only scoped recovery service
- Added ScopedRecoveryTokens internal primitive with verified email/realm, exclusive user lock, random token and Laravel hash, 30-minute expiry/60-second issue throttle, version-bound redemption, atomic single-use credential update/session revocation/audit. Explicit testing-only guard; no callers or grants; legacy paths unchanged. Added two synthetic integration tests. See docs/architecture/STAGE3_RECOVERY_SERVICE_IMPACT.md. Lifecycle writer invalidation, concurrency, cutover and independent review remain blockers. NOT RUN; no deployment.

## E2c2b — scoped recovery lifecycle generation
- Additive migration introduces recovery_generation on users and scoped tokens with PostgreSQL triggers for email/verification/status/password/security-version changes and platform role assignment lifecycle. Token service binds both version and generation; existing session version semantics unchanged. Two restore-state regression tests added. See docs/architecture/STAGE3_RECOVERY_LIFECYCLE_IMPACT.md. NOT RUN; migration not applied; existing broker unchanged, service testing-only, no grants or API. Lock ordering, privilege and independent review remain gates.

## E2c3a — inactive recovery API and request queue
- Add separate scoped_recovery_requests migration and ScopedRecoveryController with four POST endpoints behind testing environment + explicit default-off test config + realm flag. Existing CSRF/rate limits reused, request payload encrypted with server-selected realm; uniform 202, no user lookup; reset delegates to scoped token service. No worker/mail, runtime grants, legacy change or UI links. Three HTTP regression cases added; NOT RUN. See docs/architecture/STAGE3_RECOVERY_API_IMPACT.md. No migration applied, merge, or deployment.

## E2c3b — synthetic recovery worker
- Added ScopedRecoveryWorker, additive queue phase/lease/attempt migration, test-only console command, current-token check and two integration tests. Atomic token issuance + encrypted delivery, bounded claim/retry/cleanup, lease fencing and array-only test transport. No actual SMTP, new grants, scheduler or functional reset UI. See docs/architecture/STAGE3_RECOVERY_WORKER_IMPACT.md. NOT RUN; migration not applied; concurrency, security and cutover gates remain.

## E2d — isolated recovery browser pilot
- Four test-only scoped recovery GET pages, Arabic RTL shared view and local JS, matching synthetic worker links. Fixed realm endpoints, CSRF/POST, fragment scrubbing, in-memory token, disabled-by-default/no-JS submission and pagehide clearing. No public/legacy links or production activation. Two HTTP boundary tests added; NOT RUN. See docs/architecture/STAGE3_RECOVERY_UI_IMPACT.md. Browser execution, SMTP, concurrency, privileges, cutover and independent review remain pending.

## E3a — unified login and synthetic cutover rehearsal
- Centralized ScopedRecoveryPilot gate. Landing links organization login only during explicit test pilot; organization and platform sign-in link to their own scoped recovery, legacy forms omitted during pilot. Legacy recovery HTTP/page/worker paused in pilot only; no token/queue deletion or production activation. Two HTTP regression cases and static preview parity update. See docs/architecture/STAGE3_UNIFIED_CUTOVER_IMPACT.md. NOT RUN; real cutover/rollback, privileges, SMTP and independent review pending.

## E3b — synthetic recovery transition rehearsal
- Added explicitly opted-in, testing-only ScopedRecoveryTransition restricted to li_test, invalidating both token stores and request queues atomically with bounded table locks and audit. No HTTP/Artisan entry point, no execution or production authorization. Two integration cases added; NOT RUN. See docs/architecture/STAGE3_RECOVERY_TRANSITION_RUNBOOK.md. Production quiescence/fencing, retention approval, privileges, SMTP, full-factor-loss recovery and independent review remain blockers.

## E3c — integration source review
- Hardened malformed email limiter keys, revalidated durable worker claim/lease and token just before synthetic mail, hid platform dashboard link until recovery codes acknowledged or MFA challenge succeeds. Added two regression cases; NOT RUN. See docs/architecture/STAGE3_INTEGRATION_REVIEW.md. Stage 3 remains blocked on independent review, CI, real SMTP/grants and production cutover/fencing. No merge or activation.

## H1a — identity lifecycle hardening
- Added PostgreSQL migration advancing security_version for platform grant/revoke/restore and user status transitions, preserving recovery_generation, rejecting role-history deletion/TRUNCATE and version decrease. SessionIdentity reloads current user. Four regression tests and fixture expectation updates. NOT RUN; migration not applied. See docs/architecture/STAGE3_H1_IDENTITY_HARDENING.md. H1/H2 privilege, audit, concurrency and review remain open. No merge or activation.

## H1b — credential and MFA enrollment lifecycle
- Add unapplied migration advancing security_version on email/verification/password hash/confirmed MFA change and clearing pending MFA on version change. Login and MFA confirmation capture version under lock; session-bound pending enrollment, locked password checks. Three new tests and existing fixture adjustments, NOT RUN. See docs/architecture/STAGE3_H1_CREDENTIAL_HARDENING.md. Legacy broker invalidation, role audit, DB privileges, concurrency and independent review still open.

## H2a — runtime identity column privileges
- Replace broad users INSERT/UPDATE grant with explicit allowed columns in the post-migration grant script; registration uses default status/counters, administrative fixtures owner-only. Explicit scoped table denial, no new grants for recovery. Three permission tests added. NOT RUN; grant script not applied. See docs/architecture/STAGE3_H2_DATABASE_PRIVILEGES.md. Effective inherited privilege checks, owner operations audit and production recovery roles pending.

## H2b — effective runtime database boundary
- Added RuntimeDatabaseBoundary read-only catalog check to production SafeRuntime: direct restricted role, no memberships/CREATE/ownership, column ACL boundaries, private recovery denial, audit insert-only and tenant ENABLE/FORCE RLS. Three integration tests with synthetic restored ACL fixtures. NOT RUN; no grants applied. See docs/architecture/STAGE3_H2_EFFECTIVE_BOUNDARY.md. H2c isolated recovery roles and audited owner operations pending; policy/ACL review and latency evidence required.

## H2c1 — synthetic recovery workload ACL contract
- Add rollback-only li_test SQL role fixture (intake, worker, redeem NOLOGIN) and one regression test for ACL separation/actual intake insert. No runtime grants or role provisioning; existing ORM cannot use this contract unchanged. See docs/architecture/STAGE3_H2_RECOVERY_ROLE_CONTRACT.md. NOT RUN. Narrow transaction interfaces, separate credentials, owner operation audit and H2c2 remain open.

## H2c2 — audited platform assignment lifecycle rehearsal
- Bootstrap rejects any historical super_admin assignment; test-only PlatformRoleLifecycle revokes/restores existing roles under ordered locks with version/session invalidation and atomic actor/target audit. Five regression cases added, NOT RUN. See docs/architecture/STAGE3_H2_ADMINISTRATIVE_AUDIT.md. No new grant or production interface; operator approvals, full-factor recovery, arbitrary owner DML and workload wiring remain blocked.

## H3a — scoped recovery expiry and bounded cleanup
- Deadline rechecks at issuance/redemption/claim/dispatch, expired acknowledgement fencing, bounded malformed ready-row scan and expiry-only token cleanup. Three regression methods plus isolated expiry assertion fix. NOT RUN. See docs/architecture/STAGE3_H3_RECOVERY_RELIABILITY.md. H3b concurrency/crash/mail evidence, production roles/SMTP and cutover pending.

## H3b — concurrency and failure regression coverage
- Added two independent PostgreSQL connection regression for locked-row skipping, unique claims and rollback/retry of uncommitted preparation; mock array-mail failure test for five attempts with same token, distinct leases and no duplicate issuance. Synthetic sender fixed to example.test. NOT RUN. See docs/architecture/STAGE3_H3_CONCURRENCY_FAILURE.md. Actual crash/failover, SMTP and independent review pending; H4 cutover next.

## H4a — persistent recovery mode fence rehearsal
- Add private singleton mode/epoch schema and synthetic compare-and-swap transition + shared-lock operation fence; both-store invalidation atomic with epoch update. Runtime access explicitly denied. Three tests added, NOT RUN. See docs/architecture/STAGE3_H4_MODE_FENCE.md. Existing routes/workers not yet wired; H4b integration, legacy lifecycle, concurrent fencing and production approval remain pending.

## H4b1 — scoped recovery fence integration
- Default-off synthetic fence wraps scoped HTTP/token/worker DB operations with explicit process epoch; mismatch generic 503, legacy mutations/worker blocked during rehearsal. Two tests added and H4a fixture updated. NOT RUN. See docs/architecture/STAGE3_H4_FENCE_INTEGRATION.md. H4b2 legacy generation, transition concurrency and production enforcement remain open.

## H4b2 — legacy broker identity binding
- Add unapplied migration binding new legacy tokens to user ID/security_version/recovery_generation; HTTP checks binding before existing broker validation. Legacy worker verifies eligibility. Narrow legacy broker grants and reject token row updates; three tests added. NOT RUN. See docs/architecture/STAGE3_H4_LEGACY_TOKEN_BINDING.md. Pre-migration links require re-request after rollout; coordinated deployment, legacy queue age, transition concurrency and production isolation pending.

## H4c1 — transition lock and audit rollback regressions
- Correct malformed SQL dollar delimiter in unapplied H4b2 migration; add two PostgreSQL regressions for shared/exclusive contention and audit-failure rollback of both stores and mode/epoch. NOT RUN. See docs/architecture/STAGE3_H4_TRANSITION_REGRESSIONS.md. H4c2 legacy queue binding/age/durable delivery pending.

## H4c2 — legacy queue binding and durable delivery
- Add legacy queue phase/lease schema, encrypted request identity snapshot, 30-minute request age, bounded cleanup, atomic broker preparation and same-token retry with mail outside transaction. Three regression methods added, NOT RUN. See docs/architecture/STAGE3_H4_LEGACY_QUEUE_ISOLATION.md. Mixed binaries require quiesced rollout; timing, SMTP, production enforcement and role isolation pending. H5 next.

## H5a — full-factor-loss policy and fail-closed enrollment
- Reject fresh MFA enrollment/confirmation if either confirmed secret or timestamp remains; privileged MFA guard requires secret as well. Three regression cases added; NOT RUN. Proposed independent verifier/approver and last-operator recovery policy in docs/architecture/STAGE3_H5_FULL_FACTOR_RECOVERY_DESIGN.md. No factor-reset mechanism or production approval. H5b case lifecycle pending approved details.

## H5b — inactive MFA recovery case storage
- Private append-only case/decision tables with target and actor version snapshots, expiry, distinct verifier/approver, ordering and terminal rejection/approval constraints. Runtime ACL denied; three regression methods added, NOT RUN. See docs/architecture/STAGE3_H5_RECOVERY_CASE_STORAGE.md. No authority designation, actual approval service, audit integration or factor replacement. H5 execution blocked on approved policy; H6 may proceed independently.

## H6a — internal browser IAM API contract
- OpenAPI 0.2.0 describes 16 browser IAM/platform provisioning operations, CSRF/MFA/legacy and testing-only scoped recovery, corrected logout 204. Static route/method/status/reference regression added; client CI triggers on relevant Laravel changes. NOT RUN. See docs/architecture/STAGE3_H6_API_CONTRACT.md. H6b browser coverage and remaining contract scope pending; H5c blocked.

## H6b — browser realm separation regression
- Add synthetic seed and independent Playwright realm-enabled/scoped-disabled loopback scenario using li_app server; existing browser test retained, CI step added. Checks wrong realms, MFA, CSRF, dashboard boundary, one-use code replay, logout, headers and responsive widths. NOT RUN. See docs/architecture/STAGE3_H6_BROWSER_REALM_COVERAGE.md. Enabled scoped browser path and production evidence remain open; H7 next.

## H7 — consolidated readiness and documentation consistency
- Consolidate source scope, default-off flags, open risks, dependency order, baseline GitHub evidence and H8 exit gates in docs/architecture/STAGE3_H7_READINESS_REGISTER.md. H5c not implemented; Stage 3 merge and production activation BLOCKED. Historical evidence retained, no new execution. No runtime, schema, grant or CI change.

## H8a — targeted source consistency corrections
- Fix lower-case ULID compatibility in legacy queue and synthetic role lifecycle; reject malformed/foreign scoped token hashes before algorithm-verifying hash check; preserve rate limits in stale-epoch regression and strengthen delivery assertions. Two new tests and existing regression adjustments, NOT RUN. See docs/architecture/STAGE3_H8A_SOURCE_REVIEW.md. H8 remains open; no merge/activation.

## H8b — database boundary review
- Extend runtime catalog check to reject destructive tenant/provisioning grants, unexpected RLS policy shape and missing/disabled critical trigger shape. Add unapplied positive identity security_version constraint and three regression methods. NOT RUN. See docs/architecture/STAGE3_H8B_DATABASE_BOUNDARY_REVIEW.md. Policy/function semantics, workload roles, migration/lock costs and executable verification remain open; no merge or activation.

## H8c — verification handoff (blocked)
- Add exact-baseline verification register, observed workflow metadata and required evidence order; harden disposable browser fixture/cleanup and separate synthetic CI owner/runtime credentials. No executable verification. H5c and H8c remain BLOCKED; Stage 3 not closed. See docs/architecture/STAGE3_H8C_VERIFICATION_HANDOFF.md. No merge/activation.

## 2026-11-27 — agent handoff and Stage 4A planning
- Baseline 0d4444aa0200f99ef935ebec180d61be7e176738. Add root AGENT_HANDOFF.md (linked from AGENTS/README), consolidate branch/status/owner directions and next safe task. Stage 4A BR-005 design in docs/architecture/STAGE4_REGISTRATION_DESIGN.md; separate pending application and email proof, no operational activation or public registration route. Proposals and dependencies not approved for implementation. All checks NOT RUN; H5c/H8 and geography remain open. No runtime/schema/CI changes or merge.

## 2026-11-27 — Stage 4A.2 policy decision packet
- Baseline 0693c6f4aba1ad66a487c53b72125002c9b5c75f. Registration R4-01–08 proposed; email-first private application, deferred password/normal identity, limited status context, no approval/entitlement bypass, Stage 5 handoff and dashboard projection boundaries. See docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md. Policy acceptance pending, H5c/H8/geo gates open. No runtime changes; NOT RUN. AGENT_HANDOFF updated.

## 2026-12-01 — H8d tenant identifier review
- Four tenant/member validation paths accept valid lowercase/uppercase ULID syntax with strict end and range; stored ID unchanged, authorization unchanged. Two standalone suites extended and FoundationTest regression added. NOT RUN. See docs/architecture/STAGE3_H8D_TENANT_IDENTIFIER_REVIEW.md. Stage 4A approval and H5c/H8c remain blocked.

## 2026-12-01 — Dashboard session controls

Baseline `df8d7b6b789df33705a87b1c4b2336151e8e099e`. Stage 3 platform session controls: the protected dashboard renders the current operator email and a CSRF-protected browser logout form. The platform-only POST delegates to AuthController::logout then redirects to platform sign-in. Stage 4–8 business dependencies remain open. Verification: NOT RUN.

## 2026-12-01 — Owner approval for laboratory application review

Baseline `6cde832ed0ddc1e9ac55ff8b4bfc0c6950581c5d`. BR-005 and Stage 5 handoff: see [approved manual review, decision fields and post-approval state](docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md). Remaining policy choices and upstream implementation gates stay open. Documentation only. Tests NOT RUN. Rollback: revert this documentation change and retain decision history.

## 2026-12-01 — Initial subscription effective date

The Super Admin selects the tier and monthly or yearly term at approval. The term starts once, when activation succeeds after password setup and MFA and the laboratory administrator gains operational access. Pending setup or failed activation consumes no subscription time. Retrying the same activation preserves its original effective timestamp. Owner-approved Stage 5 product requirement. Documentation only. Tests NOT RUN. Parent `9a8087ad2f1ce3dade9d5b69b079ee8562279920`.

## 2026-12-01 — Stage 3 invitation issuer binding

Parent `adbbd465d5f686e8b18d8856f07c2b5b658d1c45`. Invitation issue records the issuer security version after identity revalidation. Registration and acceptance recheck the locked identity and the locked invitation under tenant scope. Account status and platform-role transitions invalidate prior invitations even after restoration. Historical unbound invitations require fresh authorized issuance; never backfill with the current version. Membership-only permission removal and regrant is a separate lifecycle concern. Before rollout, review an admin reissue path, schema-first deployment, lock contention and coordinated retirement of older writers/readers. Keep the migration forward-only; halt redemption if reverting the application would restore unbound acceptance. Added migration and source only; tests NOT RUN, migration not applied. H5c/H8 review and Stage 4–8 gates remain open.

## 2026-12-01 — Pending laboratory administrator invitation renewal

Parent `c1759b1caa93f59e78db43b073542215350ed05b`. Platform provisioning API now supports renewal for the original email of an outstanding administrator invitation on a pending laboratory. Fresh MFA, active platform authority, realm separation and CSRF apply. The locked organization serializes renewal and acceptance; replacement, outbox and audit commit together. Valid invitations are retained on retry. No subscription or account activation, new grants, schema or flags. Pending email delivery and real contention require verification. Regression source and API contract updated; tests NOT RUN (budget pause). Revert this increment to remove renewal while retaining issuer validation. Stage 4–8 gates remain open.

## 2026-12-01 — Platform invitation renewal UI

Parent `79804bb4b86a1b6e030339ed12c0562b9b9f8c42`. The platform shell links to the Stage 3 invitation maintenance page. Its GET uses the dashboard identity/realm/MFA gates. The Arabic form posts only to the existing renewal API with CSRF protection; fresh MFA and recipient matching are enforced server-side. No directory lookup, recipient disclosure, approval, entitlement or new permission. HTTP 204 acknowledges a usable invitation or a queued replacement, not mail delivery. Browser regression source covers guest denial, navigation and a real 409. Tests NOT RUN at owner request. Revert this UI increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Fresh MFA during administrator invitation renewal

Parent `1b649873cb9cca6e9c98912d082e1823cef2c41e`. The existing freshness denial carries a step-up marker. The renewal page offers the rate-limited existing MFA challenge only on that denial, clears the code, refreshes CSRF after session rotation and requires explicit resubmission. Recipient and laboratory input stay in page memory; no persistence or automatic renewal. HTTP regression source uses a real TOTP challenge for retry. Tests NOT RUN (budget pause); browser timing and session rotation require verification. No grants, migrations or flags changed. Revert this UI and response metadata increment together.

## 2026-12-01 — End own sessions from the platform shell

Parent `b98e81e0af08660a1d1cc2f31ff18e5f99aead93`. An explicit password-confirmed account control posts to the existing CSRF-protected, throttled revoke-all API. It clears the password field on submission and returns the operator to sign-in on success or expired identity. Security-version invalidation also affects outstanding issuer-bound invitations. No new API, grants, admin read path or migration. Browser regression source covers refusal, password clearing and retained session; existing backend regression covers successful all-session invalidation. Tests NOT RUN (budget pause). Revert this presentation increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Platform sign-in during factor loss

Parent `8d8bedc979b3714aea29e58058ea62ff07117928`. Platform sign-in explains the existing one-use recovery-code path and the full-factor-loss lockout. The entered factor is masked and cleared on submission. A browser regression covers rejected factor, cleared field and denied dashboard access; tests NOT RUN. No recovery authority or factor replacement workflow is enabled. Next H5c owner decision: designate distinct verification and approval roles, including independent coverage if the sole Super Admin is the affected account. Security/privacy review and remaining policy choices are open.

## 2026-12-01 — Recovery verification channel

The owner specified email verification for full-factor-loss recovery. Record email as the requested verification channel. The subsequent decision below resolves the approval flow. The existing design requires independent proof and approval for replacement; no verifier or approver was designated. No email challenge, factor reset or production change is implemented by this decision.

## 2026-12-01 — Recovery approval decision

The owner selected independent approval. Verification of the registered mailbox opens a recovery request. Independent proof and approval are required before controlled factor replacement. Authority designation and last-operator coverage remain open. Policy only; runtime implementation and review pending.

## 2026-12-01 — Sole platform owner and total factor loss

The owner confirmed sole operation and selected manual infrastructure-level incident recovery for the sole Super Admin if every registered factor and recovery code is lost. This supersedes the earlier second-person designation request for this specific case. No in-app request or approval workflow or backup passkey is requested for this scenario. Normal authentication and recovery-code use continue. Administrative database access is an operational prerequisite claimed by the owner, not a verified recovery capability. The exact offline procedure, audit trail and recovery drill remain unverified before production. Other accounts and laboratory application approvals retain their existing policies. Documentation only; no database access, credential changes, tests or deployment.

## 2026-12-01 — Sole-owner recovery handoff

Parent `6f980852c335ec736e57681da3a375e1c63cfa4c`. [Incident procedure outline and rehearsal criteria](docs/architecture/STAGE3_SOLE_OWNER_RECOVERY_DRILL.md). Owner policy recorded; controlled replacement and drill evidence outstanding. Tests and drill NOT RUN. Documentation only.

## 2026-12-01 — Symfony security patch update

Parent `bbdfd117582b0814066b291e18048723fe75eedc`. Application foundation job 142449253137 stopped at composer audit on HttpKernel, Mailer and Routing. Updated these three packages and the required HttpFoundation dependency to Symfony v7.4.24 in backend/composer.lock. Matched Packagist package metadata, archive references and upstream tag commits. The root manifest is unchanged. PHP/Composer was unavailable in the editing environment: the lock entries were synchronized from release metadata without running the solver. Composer validation, locked install, fresh audit and application tests remain outstanding; owner pause on test execution and Actions reruns remains in effect. Stage 3 is open.


## 2026-12-01 — Additional laboratory from a manager account

Parent `2b5c3701b8782698fc7d268d4c617214f3c243ea`. [Application flow and acceptance cases](docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md#additional-laboratory-from-an-existing-manager-account). Independent facility review, tenant membership and effective subscription for each laboratory, with a shared ordinary identity. Design only; no runtime implementation, migration or test execution. Stage 3 gates remain open.

## 2026-12-01 — Invitation delivery after renewal

Parent `1bbea39430efa0d15b7c17ca30332aca39c044b4`. The tenant-scoped invitation worker checks the stored invitation and issuer version before sending. Already revoked, expired, consumed, unbound or mismatched invitations are discarded with encrypted payload redaction and a separate terminal timestamp. Existing queue rows are checked through their token and recipient hashes. Apply the additive migration before the new worker and retire old workers together. Database checks precede mail dispatch; a concurrent state change after that check or a crash after send still requires redemption-side validation and at-least-once handling. Array-mail regression source covers renewal and repeated dispatch. Tests NOT RUN and migration not applied. No grants or activation. Rollback: stop dispatch and preserve terminal state before any source rollback.

## 2026-12-01 — Commit each invitation delivery independently

Parent `bed6e5c37061390835dccd47f28c79b8b0c7736b`. The invitation worker opens one tenant-scoped transaction per selected row, honoring the existing command limit, pending filters and SKIP LOCKED selection. Earlier sent, rejected and retry outcomes commit before the next item. A process failure after SMTP acceptance but before commit may still duplicate the current message, and transport I/O still holds that row lock. The regression observes a preceding discard from a second connection at the next mail event. Tests NOT RUN (owner budget pause); no schema, grants, deployment or merge. Rollback: revert this processing change without reverting stored delivery state.

## 2026-12-01 — Renew after delivery attempts are exhausted

Parent `9a95ec35d3b710e0492e698c9f85c968cd4ffa11`. A current invitation whose unsent outbox row reached five attempts can now be replaced through the existing authorized pending-lab renewal command. This transaction discards its payload, revokes the previous token and queues one replacement. A retry sees the pending replacement. Newly issued messages use the invitation ID as the outbox key. Historical independently keyed exhausted messages are matched by tenant and token hash in chunks; measure large tenant backlogs before rollout. SMTP acceptance before a reported failure can still produce obsolete mail. Existing discarded_at migration required; no additional migration. Regression source covers old and new keys, four vs five attempts and repeated requests. Tests NOT RUN. No production changes.

## 2026-12-01 — Application duplicate review proposal

Parent `48cdf245daae33269e762f03a77074680bbec74e`. Proposed matching and reviewer outcomes for duplicate facilities, branch exceptions, retries and concurrent approval in [Stage 4A registration policy](docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md#proposed-duplicate-facility-handling-for-the-review-queue). Owner acceptance pending. Documentation only; tests NOT RUN.

## 2026-12-01 — Dashboard registration status copy

Parent `8ec152165ce26284756a3974f8c96e9a1662aad4`. Protected dashboard describes review, plan selection, effective activation and independent additional-laboratory applications. Queue explicitly marked unavailable. Presentation only, no data access or registration decisions. Duplicate-licence handling remains proposed. Extended dashboard view regression source; tests NOT RUN under owner pause.

## 2026-12-02 — Local Composer lock verification

Verified the backend manifest and lock from `db8b1e19e79bde646eb941dc2bd7e9ef94026fb8` with Composer 2.11.3 on PHP CLI 8.4.28, using the repository's configured PHP platform 8.3.0. Strict validation (`composer validate --strict --no-check-publish`) passed. After enabling the required fileinfo extension locally, `composer install --dry-run --no-plugins --no-scripts --no-interaction` passed with 114 planned installs including dev dependencies and no ignored platform requirements. `composer audit --locked --no-interaction` exited 0 and reported no security vulnerability advisories. This supersedes the outstanding lock-validation and fresh advisory checks for this lock. No actual install, Laravel bootstrap, application tests, CI rerun, migration, security sign-off or merge. Stage 3 verification remains open.

## 2026-12-02 — Local dependency installation and Laravel CLI bootstrap

Source revision `ef4123bec976a6317f98f1e2e7018d974cf8570d`. Materialized the two locked Composer inputs and 64 backend bootstrap, configuration, source, route, view and storage files in a disposable directory, checking their Git blob IDs. Installed all 114 locked packages including development dependencies with Composer 2.11.3 and PHP CLI 8.4.28 (manifest platform 8.3.0). Re-ran install with project scripts enabled. Initially package discovery required enabling the local PDO extension; after that the normal install and discovery exited 0. Artisan reported Laravel Framework 12.72.0. With an ephemeral local application key, route:list --json reported 39 routes, 11 with platform in their path. GET|HEAD platform/dashboard listed web, throttle:identity, identity, RequireWebRealm:platform and mfa. CLI registration only. No application tests, HTTP authorization assertions, database migration, CI rerun, deployment or merge. Database-backed and independent review gates remain open.

## 2026-12-02 — Dashboard authorization on local PostgreSQL

Authorized single local regression on source `e3cef96edc2e01f45a81ce396a0c83a31e1ee8b0`. PostgreSQL 16.16 on loopback, disposable li_test database, PHP 8.4.28, PHPUnit 11.5.58. All 17 migrations applied as schema owner; grant_runtime.sql applied and application used restricted li_app. Command: `vendor/bin/phpunit --filter '/::test_platform_dashboard_requires_platform_realm_and_mfa$/' tests/Feature/FoundationTest.php`. PASS, exit 0, 1 test and 11 assertions. Guest 401; ordinary realm 403; platform session without MFA 403; MFA-verified platform operator 200; revoked platform assignment 401. Session assurance supplied by test fixtures. Browser login, actual MFA challenge and remaining suites not exercised. Local server stopped. No Actions, production change or merge. Other test execution remains paused.

## 2026-12-02 — Platform sign-in through Chromium

Source `6628050aeb457bc7ad50273a2fbd3af6149f9492`. Targeted local Playwright browser journey with Chromium headless 156.0.8078.79, PHP 8.4.28 and disposable PostgreSQL 16.16. Used repository realm seed, local HTTP router, restricted li_app for HTTP, fresh browser context and synthetic platform credentials. PASS: sign-in page 200, password POST 200, dashboard before MFA 403, one-use recovery code challenge 204, dashboard navigation 200 with own email visible, sign-out POST 303 to sign-in, subsequent dashboard request 401. One targeted journey; authenticator-generated TOTP, browser matrix and full suite not exercised. Database and HTTP server stopped; fixture removed. No Actions or production change. Independent review and remaining Stage 3 gates are open.

## 2026-12-03 — Platform authenticator browser regression draft

Baseline `e25836a9485beb96fd5b7cb82e15c51ddeb2d399` (foundation/platform-dashboard-session). Stage 3 follow-up: preserve the one-use recovery-code coverage and add a separate synthetic platform operator with no recovery code. The browser submission checks password-only denial, successful authenticator sign-in and denial when the same authenticator code is used in a second password-only session. No application code, roles, flags, migrations or CI configuration changed. Patch applicability and JavaScript syntax checked locally against the baseline source. Browser execution and PHP lint NOT RUN; the execution pause remains. After approval, start only the disposable realm environment and run `node tests/browser/realm.cjs --platform-authenticator-only`. Rollback: remove this test-only increment. Next: authorize a targeted isolated PostgreSQL/Chromium run; Stage 4A policy and independent review remain separate gates.

## 2026-12-03 — Laravel security patch for Stage 3 verification

Baseline `d42e72e14fedf43b63a2b73f655a73c56df26884`, verification-only draft PR #54. Ten of eleven triggered workflow suites passed. Application foundation passed install and physical recovery; the identity job stopped at `composer audit --locked` due to two newly published Laravel advisories and did not run subsequent integration or browser tests. Raised the minimum Laravel 12 version to 12.74 and regenerated the lock with Composer's minimal-changes solver: only `laravel/framework` moved (12.72.0 to 12.74.0). Strict Composer validation and locked audit passed locally; the audit reported no advisories. Website static checks, 11 reliability unit tests and PHP lint for the IAM permission gate and browser seed also passed locally. Exact-head rerun pending; no workflow or production change. Rollback: stop the verification branch rather than reverting to a known affected dependency on a candidate for deployment.

## 2026-12-03 — Stage 3 static analysis corrections

Verification baseline was the Laravel-patched head on draft PR #54. Hosted Composer audit passed; Application foundation then stopped at PHPStan. Declared the database-backed recovery generation property already created by migration, made nullable provisioning-row checks explicit, ordered null guards before their dependent values, identified the legacy freshness check as clock-dependent, and routed the existing throttling lookup through Laravel's documented password facade. Preserved database and recovery rules, freshness rechecks and CI gates. Local PHPStan and syntax PASS; full browser and PostgreSQL results pending exact-head CI. Revert these corrections as one commit if necessary and keep the draft gated.

## 2026-12-03 — PostgreSQL recovery queues: check immediate eligibility and retry assertion

Draft PR #54 run 47105776728 passed Composer audit, PHPStan, grants and migration. PHPUnit ran 146 tests and reported six failures; Chromium steps did not run. Set scoped recovery's initial available timestamp from the same application clock and value as creation (as the legacy enqueue does) so the fresh row is immediately eligible at the worker's comparison precision. In the legacy retry test, read the initial ciphertext on a cloned query builder so PostgreSQL's limited update does not leave a ctid selection on the builder used by the later ciphertext assertion. Assertions, phase/lease checks, grants, and CI remain intact. Local PHP lint and static analysis run before push; hosted verification pending. Revert this increment if needed; no schema or production changes.

## 2026-12-03 — Hold invitation deliveries whose outcome is unknown

Parent 1228a6f72c8b0c35b23c0bc36208f926eb668933. A PostgreSQL 16.16 rehearsal confirmed the old worker sends the same invitation twice when transport accepts but acknowledgement is interrupted. Added an additive outbox claim timestamp and commits before contacting the mailer. Verified pre-transport failures remain bounded-retry candidates; ambiguous sends stay held and are excluded from exhausted-failure renewal. An unresolved claim triggers a generic warning. Regression source covers acknowledgement loss, absence of database locks during send, and retry following a known preparation error. Independent CI and production/provider reconciliation remain separate. Pause legacy workers before rollout; do not revert to claim-unaware workers after cutover. No real SMTP, merge, or production change.

## 2026-12-03 — Read-only invitation delivery reconciliation

Parent 6ce164f17acc39185eeccaf8d7c94e8a6f30b90f. Added an opaque correlation reference to invitation mail and a bounded command for a single organization. The report selects only the correlation reference, start time and attempt count; untracked historical claims remain held. The command never decrypts, retries or edits records. Provider visibility, a permitted operations resolution workflow, and production use remain unverified. Regression source covers correlation stability and tenant isolation. No production or provider contact. Roll forward without deleting unresolved evidence.

## 2026-12-03 — Postmark candidate and staging-only correlation

Parent 507990bd28330c0e604d6f030ff02f6710eb6a44. Repository exposes generic SMTP configuration; no live provider was verified. Prepared an opt-in Postmark Sandbox metadata mapping and documented how an authorized operator can search Postmark by opaque reference. Default off, restricted to staging/testing, link/open tracking disabled on this path. Added in-memory regression for opt-in and no production metadata. Provider lookup and live delivery remain NOT RUN. No identity changes, credentials, real messages, new dependencies, or production configuration. Disable the staging option to revert metadata without altering queue rows.


## 2026-12-06 — dormant laboratory approval storage candidate

- [Merge-review scope and local checks](docs/architecture/LABORATORY_APPROVAL_STORAGE_CANDIDATE.md).
  Candidate implements the private storage slice of Stage 4/5, not
  BR-005 public intake, authorized review or activation end to end.

## 2026-12-08 — Laravel laboratory review queue candidate

BR-005 dashboard reads: `backend/app/Domain/Registration/ReviewQueue.php`,
`backend/routes/web.php`, the Arabic queue/dashboard Blade views, and
`2026_12_08_000001_add_laboratory_review_queue_reader.php` over #63 storage.
`backend/tests/Verification/LaboratoryReviewQueueTest.php` runs with the
disposable approval rehearsal, not the live grants. No writer or activation.
[Boundaries and rollback](docs/architecture/LABORATORY_REVIEW_QUEUE_BOUNDARY.md).

## 2026-12-08 — Laboratory intake to platform queue

BR-005: `SyntheticLaboratoryIntake`, the reused issuance/delivery and
confirmation services, additive private email migrations, and
`LaboratoryConfirmationController` plus its protected Blade/JS form.
The restricted rehearsal now confirms a real app HTTP request against its
own issued synthetic proof and checks the same application in the dashboard.
[Contract and remaining dependencies](docs/architecture/LABORATORY_CONFIRMATION_PILOT.md).

## 2026-12-08 — Default-off approval over confirmed registration

BR-005 and Stage 5 plan handoff: `LaboratoryApproval`, Arabic decision view
and platform routes; `2026_12_08_000002_add_laboratory_approval_pilot.php`
adds audited read and version-bound approval. Covered by the combined
disposable intake/queue/approval regression. No new activation or feature
enablement. [Merge scope and rollback](docs/architecture/LABORATORY_REGISTRATION_MERGE_CANDIDATE.md).

## 2026-12-08 — Reviewer evidence and licence matching pilot

BR-005: additional evidence POST on `LaboratoryApproval` and the approval view.
Migration `2026_12_08_000003_add_trusted_laboratory_evidence_pilot.php` adds a
private catalogue and matching claims. The runtime ACL bundle stays unchanged.
See the [pilot / next gates](docs/architecture/LABORATORY_EVIDENCE_MATCHING_PILOT.md).

Release preparation: see [laboratory release checklist](docs/architecture/LABORATORY_RELEASE_CHECKLIST.md).

## 2026-12-08 — Private Stage 5 ticket issuance

`ManagerSetupIssuer` plus `2026_12_08_000004_add_approved_manager_setup_ticket.php`
add a private receipt bound to the exact approved evidence and intended manager.
[Contract](docs/architecture/LABORATORY_MANAGER_SETUP_TICKET.md). No redemption,
activation, provisioning grant or live delivery.

## 2026-12-08 — Hosted synthetic laboratory verification

[Laboratory pilot verification](.github/workflows/laboratory-pilot.yml) runs
the [Chromium journey](docs/architecture/LABORATORY_PILOT_BROWSER.md),
populated upgrade/restore and offline Sandbox safeguards against scoped
changes. No provider credentials, Live delivery, deployment job or feature
enablement.

- The [browser rehearsal](docs/architecture/LABORATORY_PILOT_BROWSER.md) also
  checks the flags-off stop switch after both synthetic activations, without
  altering runtime behavior or enabling a deployment.

## 2026-12-16 · Laboratory web registration and first workspace

BR-005, BR-006 to BR-008 and BR-013/014 on b57c23f3. The testing-only
LaboratoryIntake and LaboratoryIntakeController accept encrypted requests
in the new stage_laboratory_web_intake migration. LaboratoryApproval can
reject a pending case with a reason. The signed recipient binds the lab name
used by NewManagerActivation. The manager enters through the existing identity,
directory and workspace permissions after a fresh password and MFA check.
See [impact, launcher and rollback](docs/architecture/LABORATORY_WEB_HANDOFF.md).
Test via tests/verification/laboratory-approval/rehearse.py with upgrade, restore
and browser options. The private local-dev inbox and gateway are disposable.
No new production runtime grants, mail, billing, clinical data or deployment.

Keep the public landing unchanged. The local pilot uses its own laboratory-start
view. Stage4ReviewEvidenceTest includes application_rejections in its isolated
multi-table rollback test so the same immutability assertion covers that new
foreign key. The separate single-table FK denial remains mandatory.

## Web intake verification follow-up

Reject the reserved reviewer identity pattern before queueing. In the
disposable database only, enforce the inbox limit at insert time and preserve
retry behavior. The local form explains a full inbox. Test manager enrollment
away from authenticator rollover. In addition to the isolated cluster restore,
the browser rehearsal now copies the populated intake and rejection into a
second disposable database and verifies the decision, grants and inbox limit.

## 2026-12-17 · Super Admin dashboard

Super Admin overview in backend/resources/views/platform-dashboard.blade.php and backend/public/identity/dashboard-*.js, platform-dashboard.js and CSS. Related queue, invitation and decision views keep their own server boundaries. Registration/PlatformDashboard.php and backend/routes/web.php use the opt-in disposable reader in tests/verification/laboratory-approval/browser-grants.sql. New UI and access checks live in local-dev/inbox-smoke.cjs and backend/tests/browser/laboratory-pilot.cjs.
[Scope, evidence and rollback](docs/architecture/PLATFORM_DASHBOARD.md).

### Dashboard verification follow-up

PR #82 initial application audit reported new advisories on seven locked packages. Refresh only the corresponding Guzzle 7.19.1 / PSR-7 2.13.8 pair and the six affected Symfony 7.4.27 components using their upstream release manifests and commit IDs. No version constraint, script, source, runtime grant or audit exception changed. Verify installation, full audit and regression checks on this exact revision. Distinguish initial reads from background polling and surface only sanitized test diagnostics.

### 2026-12-18 · Verify the current confirmation reference

The application audit and 157 foundation tests passed on 1007364b. The browser test detected a failed dashboard read before presentation. The narrow current-evidence view does not project the verification reference. Resolve it from the exact (application_id, revision) ledger row, using the existing definer boundary and the current confirmed challenge. No extra fields or SELECT grants. Re-run the full lifecycle on the candidate.

## 2026-12-18 · Manager dashboard and least-privilege staff pilot

Base 588bbcf90f3476ab56f37da49ed3db03e1c9d34e includes approved #82. BR-009/010 employee scope, BR-013–016 and IDN-002/003. See [contract, verification and rollback](docs/architecture/LABORATORY_TEAM.md). The existing laboratory-workspace view selects laboratory-team.blade.php in the disposable pilot. backend/public/identity/laboratory-team.js, laboratory-actions.js, laboratory-panels.js and laboratory-team.css reuse the platform design. IAM LaboratoryTeam, LaboratoryTeamPolicy, LaboratoryTeamReader and LaboratoryTeamController guard the new web API. See backend/tests/Feature/FoundationTest.php, local-dev/team-smoke.cjs and the private browser fixture. No production rollout, clinical privileges or new administrator role.

### 2026-12-18 · Small-screen verification and concurrent invitation test

First #83 browser run on a185218 exposed the inherited language switch hiding at 320px. Keep it available on the manager bar and exercise the narrow control. The laboratory chooser shares the header, icons and card layout. Add two-process PostgreSQL invitation contention via backend/tests/Support/team_invite_worker.php, paginated 26-employee boundaries and redacted access-denial events. Re-run on the integrated revision.

## 2026-12-18 · Shared subscription term and read-only deputy

Based on 4e88c1716abb81e6994cea3bb8963d38503ea00e (#83). BR-006–012 organization isolation, IDN-002/003. [Plan, interfaces, impact checklist and recovery](docs/architecture/LABORATORY_RENEWALS.md). See backend/app/Domain/Iam/LaboratoryTerm.php, backend/app/Domain/Registration/LaboratoryApproval.php, backend/public/identity/dashboard-subscription.js, backend/app/Domain/Iam/LaboratoryTeamReader.php and tests/verification/laboratory-approval/subscription-fixture.sql. Additive ledger, renewal, shared session gate and read-only directory in the isolated pilot only. Node client suites, syntax, structural and quality controls verified locally. Application and recovery verification tracked per PR head. No production grants, patient restrictions or pricing.

### 2026-12-18 · Include renewal history in protected ledger probes

The first #84 rehearsal on 0053641 reached PostgreSQL's child-FK restriction before exercising the append-only statement trigger. Stage4ReviewEvidenceTest and Stage5ApprovalLedgerTest now include the child in the complete group, retain the original SQLSTATE assertions and separately verify parent refusal, child immutability and runtime read denial. No CASCADE or runtime grant changes. Re-run the full verification suite on the new head.

### 2026-12-18 · Renewal recovery and repeatable session checks

All 14 jobs passed at 81c998f7, including 163 application tests, 10 pilot tests, 21 durable table fingerprints and the browser expiry/renewal race. Independent follow-up found two wall-clock dependencies in the deputy tests. Pin the old session and cross the fresh-login boundary before authentication. Keep the membership session fence active in the isolated DB if the team UI is stopped. Extend tests/verification/laboratory-approval/rehearse.py and local-dev/verify_renewals.py to restore a populated second-lab renewal, enforce immutability and prove renewal does not lift staff pauses or override manager suspension. Check the final PR head for results.

### 2026-12-18 · Read back the renewal before backup

The a0024559 populated non-web case probe combined a write and a count in one SQL expression, which could use the pre-write snapshot. Verify the return value and then independently require exactly one row for the intended application, revision and term before testing immutability and recovery. No application or privilege change. Retain the full restore and browser run.

## 2026-12-19 · Administrative audit pilot

The approved #84 merged to bc3b3d7 with all 16 main jobs passing. ADR 0004 step 7 adds the [restricted administrative audit pilot](docs/architecture/ADMINISTRATIVE_AUDIT_PILOT.md) to the existing platform dashboard. The deployment grants remain unchanged. See AdministrativeAudit.php, dashboard-audit.js, the staged reader-grant migration, disposable administrative-audit-v1.sql and check-audit.sql, local-dev/audit-smoke.cjs and laboratory-pilot.cjs. Keep the pilot local and synthetic. Check the exact candidate's protected workflows, 22 durable table fingerprints, browser-copy revocation and CODEOWNER approval before integrating. No production, external provider or clinical enablement. Retain the #84 fallback.

### 2026-12-19 · Audit verification follow-up

Candidate 51a240d passed 165 foundation tests, isolated recovery, audit SQL and HTTP, and the audit layout checks. The final throttle probe stopped at an ambiguous CSRF locator shared by two account forms. The UI and test now identify the exact sign-out form. The fixture also asserts grant lock contention using two real database connections. Recheck the complete candidate and the actor throttle on the new revision.

### 2026-12-19 · Local gateway and audit limit

Revision 76404f8 passed the two-connection grant lock check. The direct Playwright POST in the final throttle probe lacked the loopback Origin required by the gateway. The test now asserts rejection without Origin before sending same-origin requests and requiring both successful reads and throttling. No application or gateway changes. Recheck the latest run.

## Geography branch history through 0ba979a (pre-integration evidence)


## Iraq geography catalog v1 (BR-018–024, partial)
- `backend/database/migrations/2026_11_24_000002_seed_iraq_governorates.php` seeds 19 governorates including Halabja with internal stable codes and source references; tests in `backend/tests/Feature/GeographyTest.php`.
- `scripts/database/geography_benchmark.sql` compares unindexed/indexed synthetic 100k-row query plans; application-foundation CI archives evidence. Results NOT RUN at authoring; no production performance claim.
- See `docs/architecture/IRAQ_GEOGRAPHY_CATALOG.md` for official legal sources, pending district/subdistrict provenance and rollout limits. Existing tenant RLS and data unchanged. Independent migration and CI review required.

- Partial hierarchy increment: `backend/database/migrations/2026_11_24_000003_seed_halabja_hierarchy.php` adds one Halabja district and four subdistricts from the Ministry's 2023 approved hierarchy announcement; `GeographyTest.php` verifies parent mappings and provenance. Current national lower-level completeness and later boundary changes remain unverified. CI re-run pending on updated head; no production changes.

- Geography reconciliation: historical CC BY 4.0 candidate snapshot `docs/data/iraq-geography-historical-candidate.json` (101 districts, 294 subdistricts; not runtime imported), additional Ministry-announced partial hierarchy migration `2026_11_24_000004_seed_ministry_geography_updates.php` and tests. Catalog now contains 19 governorates, 8 districts, 10 subdistricts when migrated. National current coverage is incomplete; CI and designated review pending. No production change.

- Official 2022 historical reconciliation baseline `docs/data/iraq-official-2022-transcription.json`: 18 governorate groups, 171 district groups, 429 observed administrative-unit rows vs 430 published (Baghdad discrepancy of one); 164 explicit centres and 265 child rows including one ambiguous classification. Not imported into runtime. Current legal hierarchy, official codes and independent transcription review remain pending.

- Official 2023 coded reference `docs/data/iraq-official-2023-coded-partial.json`: Anbar and Baghdad, 27 district groups, 59 unique statistical unit codes (27 centres and 32 subdistricts), checked for parent-prefix consistency; historical review data only, not runtime. Baghdad's detailed count remains 36 vs historical aggregate 37. Current national completeness unverified.

- Expanded official 2023 coded historical reference to eight governorates (Anbar, Baghdad, Babylon, Wasit, Dhi Qar, Basra, Duhok, Kirkuk): 79 district groups, 78 listed centres, 102 subdistrict rows, 180 unique codes with prefix consistency; no runtime import. Remaining ten historical governorate tables and current legal reconciliation pending.

- Historical 2023 coded reference now covers all 18 report governorate tables: 171 district groups, 165 centre rows, 264 child rows, 429 unique unit codes. Final ten tables extracted from PDF text (Qadisiyah screenshot confirmed). Prefix/uniqueness validation performed during generation. Independent bilingual/semantic review and current legal hierarchy reconciliation remain pending; no national runtime import. Halabja separately documented. CI pending for updated head.

- `docs/data/iraq-geography-change-register-2026-11-24.json`: 27 sourced changes/map decisions; 10 resolved historical-code references; preserves duplicate announced code 35121 and Babylon prefix conflict, old Ur 33016 vs New Ur 33019 label correction requirement, and missing legal parent/code mappings. Review-only, no runtime import or production operation. National completeness remains blocked on current official directory and independent semantic review.

- Migration `2026_11_24_000005_seed_verified_geography_additions.php` adds Muqdadiya and Sensel, Eridu and New Dhi Qar; corrects New Ur display label without changing ID/code/parent. Direct Ministry sources 33188 and 40664. Intended seed totals 19 governorates / 9 districts / 13 subdistricts, partial only. GeographyTest covers affected rows and source/parent invariants; final CI and independent migration review pending. No historical bulk import or production changes.

- Updated geography change register to 32 Ministry records (Mandali, Qara Tapa/Jabbara/Koks, Salihiya). Row-level reconciliation `docs/data/iraq-geography-reconciliation-2026-11-24.json` pins source blobs and classifies all 435 historical district/child rows; 14 change references matched, 377 current-unverified rows, 40 semantic blockers, 2 announced-code collision rows, 4 seed-parent matches, 8 changed/seed-prepared, 4 changed/not-seeded. Import explicitly blocked; no runtime or production changes. Independent review and current directory still required.

- Geography migrations 000006 and 000007 add documented district and subdistrict references, including the two promoted districts with unresolved official codes and Al-Khor under Al-Zubair. Intended partial seed counts: 19 governorates, 15 districts, 17 subdistricts. Tests cover parentage, stable IDs and disputed-code exclusion. Reconciliation register synchronized; current national directory still missing. No bulk import or deployment; CI and independent review pending.

- Official February 2024 aggregate count reconciliation `docs/data/iraq-geography-2024-count-reconciliation.json`: 173 district groups and 432 in published subdistrict column, diagnostic differences concentrated in Diyala, Basra and Baghdad relative to historical coded snapshot. Candidate Al-Tayeb/Amara parent documented with secondary-source limitation; Al-Rabee final directory status pending. Review-only; no runtime changes or completeness claim.

- Migration `2026_11_24_000008_seed_khairat_district.php` adds Karbala Al-Khairat as district (Ministry 37453; 2026-05-13; code 25071), crosswalks historical 25033, and adds classification/provenance test. Partial intended totals 19/16/17; register 33 decisions. Incomplete community dataset screened out. National import gate remains false; CI and independent review pending.

- Official 2024–2025 statistical abstract obtained (AAS2024/01.pdf). 2023 aggregate 171/429 matches historical coded totals; 2024 Baghdad detailed table corroborates two additional units. Migration 000009 adds Risafa, Adhamiya, Zaafaraniya (23015) and Al-Rabee (official code unverified), with stable IDs and tests. Partial intended totals 19/18/19; 34 change records. National current completeness unverified; no bulk import or deployment. New CI and independent review pending.

- Batch visual reconciliation `docs/data/iraq-geography-2024-visual-reconciliation.json`: nine governorate tables, 91 district groups / 95 child rows, 184 historical keys linked to crosswalk plus two additional Baghdad rows. Statistical 2024 evidence only, historical codes retained separately and legal 2026 verification pending. Import gate remains false; no runtime changes. CI on new head not verified.

- Remaining 2024 tables reviewed in `docs/data/iraq-geography-2024-remaining-tables-review.json`: 251 historical keys, 204 name/group correspondences, 47 exceptions/later changes, 13 additional/reclassified source rows. Mixed visual and parsed-text evidence explicitly recorded. Crosswalk now has 2024 comparison evidence for all 435 historical keys across 18 tables. Not current legal verification; no national import or runtime changes. CI and independent semantic review pending.

- Unreleased draft seed 000004 corrected to unify Nukhayla (Kifl) district, retaining ID 0207 and both child IDs 0208/0210, with separate provenance. Regression test and register/crosswalk updated; intended partial counts 19/17/19. No persistent database mutation. Any previously applied draft requires a reviewed forward reconciliation; fresh CI and independent review pending. National import remains blocked.

- Migration 000010 adds Kirkuk district and five corroborated subdistricts without assigning unverified official codes. Intended partial counts 19/18/24; register 33/34 prepared including code reservations, Al-Tayeb parent pending. `scripts/database/validate-geography-review.mjs` read-only structural audit: core function passed real data and three negative mutation cases; CLI wrapper and new CI not verified. National import remains blocked; no production changes.

- Read-only `scripts/database/plan-geography-review.mjs` and generated `docs/data/iraq-geography-import-review-2026-11-24.json`: 435 historical rows grouped by governorate; 23 existing seed references, 2 existing official-code holds, 343 need current legal evidence, 67 need identity/semantic review; 233 overlapping parent-review dependencies. Seven core checks passed, including duplicate/orphan/open-gate rejection. Zero new rows approved; no database mutation, national import remains blocked. CLI and new CI not verified.

- 2026-11-25: migration 000011 proposes Amara district / Tayeb subdistrict (Ministry code 34013; local parent reports, independent review pending). Intended partial totals 19/19/25; 34 collected decisions have draft seed references including 10 reservations. National import still blocked. Refreshed crosswalk/queue; 435 unique historical keys and pinned inputs checked. Previous head 4bd6f00 real CI: PostgreSQL 16.16, 100k synthetic rows, 438 matches, execution 12.822 ms Seq Scan vs 1.089 ms composite-index Bitmap Scan; 69 tests / 388 assertions. New B-tree column-order and Tayeb regression tests added; latest CI and independent review pending. No extra schema, index or production changes. Single central database retained.

- 2026-11-25 owner-directed gate: complete the geographic directory before any next-stage work. New review-only `docs/data/iraq-geography-2024-census-district-review.json` covers 181 census district rows across 18 historical governorates, both mirror page images inspected; all population sums reconcile, 143 normalized name matches, 16 alias candidates, 9 historical identity holds, 13 explicit identity/promotion reviews. 168 historical district keys linked; three unmatched. `scripts/database/validate-census-district-review.mjs` core passed fetched data and six negative mutations; CLI/CI unverified on new head. Official full census PDF too large to retrieve; census is statistical, not current legal directory or current codes. Stage transition blocked until authoritative full catalog, semantic review, versioned import, PostgreSQL/CI/performance verification and owner acceptance. PR 53 separate, no further next-stage work; no merge/deployment/runtime change in this increment. Single indexed PostgreSQL architecture retained.

- Regional geography review: official order effective 2024-05-09 confirms Khurmal district within Halabja. Corrected unreleased migration 000003 preserving ID 0103 and code; regression excludes duplicate child. Intended draft totals 19/20/24. New regional review JSON records eight units (one corrected, seven review-only candidates), KRSO regional 46 districts vs governorate subtotal 45 with no dated reference. Register/crosswalk/queue/census pins synchronized and checked; national import remains closed. Prior head 8c2b74e had ten successful checks; new CI and independent review pending. No production or next-stage changes; previously applied draft needs reviewed forward reconciliation.


## Governorate index benchmark V2 (2026-11-25)
- Expanded disposable synthetic benchmark to configurable 100k–1M rows, exact row-count and 19-governorate coverage checks, intentionally skewed distribution, dense/sparse governorate-only, composite-filter and limited ordered query scenarios, two repetitions per phase, JSON EXPLAIN ANALYZE BUFFERS and index size. No forced planner behavior or timing threshold. Synthetic distribution is not official statistics; cache order, temporary table and absence of concurrent writes/RLS limit interpretation.
- Added independent geography-index workflow on PostgreSQL 16 with actual migrations and one-million-row evidence artifact; existing foundation workflow and security tests remain unchanged. No migration, grant, application or production changes. District/subdistrict performance, concurrency and actual authorized platform directory queries remain outside this increment. Execution and independent review NOT VERIFIED; previous workflow failures lacked logs. Revert these test/documentation commits to roll back; no persistent data changes.

## 2026-12-20 · Geography reader and review

[Integration and gates](docs/architecture/GEOGRAPHY_INTEGRATION.md) for #52 joins 0ba979a6b8c0a7b97329631914a49a43174eb0b0 with main c97de07bd615b23c3e7cefdfe01c4d85dbfc98ec. Geography owns IraqCatalog and the optional platform directory. The ten staged migrations supply 19 governorates, 20 districts and 24 subdistricts. The historical queue remains closed. The 2026 comparison holds two discrepancies despite a balanced national total. No address backfill. Keep registration synthetic.

Local evidence tests passed (4), client tests passed (8 + 4 + 14), strict quality contract passed. GeographyTest, geography_checks.sql, laboratory-pilot.cjs, geography-smoke.cjs and the 100k/1M index measurements need hosted confirmation. Recheck the exact PR head and owner review. No national completion, clinical transition or deployment. Review the 130 child candidates and current legal parents separately.

## 2026-12-24 · BR-005, BR-011/015/016 · Registration and platform session pilot

Based on eb4bfe88 and booking defaults 443c08bb. The bilingual landing leads to a five-step Arabic application. The sealed profile and optional synthetic images are read through the audited reviewer function. Email confirmation remains mandatory. The reviewer checks evidence, then accepts the requested tier and term or rejects with a reason. Manager setup starts after approval. Platform login MFA remains required. Platform decisions and audit reads rely on the verified session, increasing risk if a session is left unattended. Team step-up is unchanged.

Local only. Use @example.test. The typed location is unverified and the fixture still uses ZZ. No patient booking enforcement, real provider, pricing, clinical data, deployment or app release. The patient store URLs are optional environment settings. The migration is additive. Roll back the code together with the compatible local fixture in a new disposable instance, preserving the original environment if needed.

Passed node local-dev/portal-unit.cjs (DOM doubles), node --check for changed client and smoke scripts, Python gateway parsing and git diff --cached --check. Full browser and PHP/PostgreSQL integration, security scans, load tests and protected CI NOT RUN in this workspace. Verify the Docker flow for both outcomes, plan tampering, reviewer authorisation and session expiry before merging. Independent security review pending.

## 2026-12-24 · BR-005/011 · Local intake verification and receipt

From 4d3dfb0f. A reference is displayed after confirmed email. The form retains inputs on failed submission. The reviewer dashboard reads requested term, tier and capacity separately from approved subscriptions. Existing nullable records remain readable. The new columns are additive and the grants are fixture-only. Roll back with the previous pilot on its own disposable database.

Passed node local-dev/portal-unit.cjs, node --check on changed scripts, Python syntax checks, git diff --cached --check and isolated gateway HTTP checks (204, 400, 403). CHECK-INTAKE.cmd runs docker compose run --build --rm --no-deps app --check-intake on a disposable database with no published ports. The HTTP check covers confirmation, one platform MFA, separate rejection and approval, changed plan/term denial, invitation and logout. NOT RUN here: Docker/PHP/PostgreSQL, browser, protected CI and security/load suites. No production approval.

## 2026-12-24 · BR-005 · Plan selection

The local registration step previews the configured monthly quota, illustrative average over 26 working days and annual total of 12 monthly allocations. No changes to authorisation, billing or booking enforcement. Revert the Blade, CSS and JS together to restore the former picker. Passed node local-dev/portal-unit.cjs (DOM doubles, five tiers and both terms) and node --check backend/public/identity/apply.js. Browser, PHP, database, CI and deployment not run.

## 2026-12-24 · BR-005/011 · Editable laboratory plan catalogue

From fd4679b5. Local-only /platform/plans uses verified platform sessions and a fenced PostgreSQL publisher. PlanCatalog, the version_laboratory_plans migration, the disposable grants and registration picker replace the five-code approval checks with catalogue references and preserve the event/term constraints. The immutable revision pins price, limits and feature choices with each web intake. Issuing staff invitations counts eligible accounts plus open invitations. Deputy assignment uses the bound plan. Older receipts without a pinned offer retain prior behaviour. A new plan version does not rewrite existing agreements. Renewals extend the same entitlement. Prices are display terms only. Proposed clinical, booking and other unimplemented features are labelled planned, not operational. No production changes. The temporary database is discarded on stop.

Passed node local-dev/portal-unit.cjs, node local-dev/plan-refresh.cjs (DOM doubles), node --check on changed scripts, Python AST parse, template directive balance and git diff --cached --check. NOT RUN: actual PHP/Blade compilation, Docker, PostgreSQL migration, live browser, protected CI, security and performance checks. Run CHECK-INTAKE.cmd on a disposable host and exercise concurrent publishing, grants and workforce caps before merging. Independent review pending. Roll back by returning to v11 with its own clean pilot DB, never by reverting the application on an upgraded DB containing custom codes.

## 2026-12-24 · BR-005/011 · Portal and persistent Docker pilot

From b318985a. The Arabic/English home page includes an animated SVG with motion controls, a plan matrix with term handoff, planned-service and phone previews, FAQ and local privacy and use notices. The support form encrypts synthetic messages for the fenced platform inbox. No external delivery, real patient data or production approval. Login and intake styling share entry.css.

Docker v13 normal starts use the named li-system-pilot-v13 volume. The pilot directory contains PostgreSQL, private local operator state, application keys and the simulated inbox. Treat the whole volume as sensitive. Protect the Docker host. Shut down with STOP.cmd, never delete the volume to restart. A normal restart reuses the cluster and keys. The gateway URL changes and expiring proofs remain time limited. Verification uses a separate temporary cluster. No automatic import of ephemeral v12. Preserve the volume on rollback and use an independent v12 environment. Future schema upgrades require explicit migration handling. The 25 application fixture limit remains.

Passed python -B local-dev/test_durable.py (filesystem isolation and lock, private atomic state, repeated reopen and incomplete state rejection), node local-dev/landing-unit.cjs, portal-unit.cjs and plan-refresh.cjs (DOM doubles), Python AST and Compose YAML checks, git diff --cached --check. NOT RUN here: real browser rendering and device tests, PHP/Blade, Docker/PostgreSQL, protected CI, security and performance suites. Run CHECK-INTAKE.cmd to exercise authenticated support, plan edits, decisions and restart/decryption in isolation, then verify normal Docker stop/start with synthetic data before release.


### 2026-12-24 · Local pilot v14, phase one review pending

Base `ee5a634fbea10e40bf6a507d50588428ce87d15e` on `config/monthly-app-booking-slots`. Local synthetic pilot only. No LIS, live mail, production access, deployment, release approval or merge. See [phase one](docs/architecture/LOCAL_PHASE_ONE.md) for evidence, limitations, acceptance checks, geographic provenance and recovery constraints.


### 2026-12-24 · Phase one v15 implementation handoff

Base bf82ce56685d022b4823f77a2f9c0c598e1caa17. [Review, remaining gates and rollback](docs/architecture/PHASE_ONE_V15.md) and [geography ledger](docs/architecture/registration-geography-v15.csv). Updated selection aliases, address attestation, disabled-intake rendering, isolated SMTP preparation and restricted worker grants. All v15 execution tests NOT RUN by owner request. Real sender, reviewed HTTPS intake and confirmation, full legal geography, CODEOWNERS and protected merge remain pending. No live activation or LIS changes.


### 2026-12-24 · v16 owner decisions

Owner accepted the current registration geography for project use and selected Resend. [Configuration and handoff](docs/architecture/RESEND_V16.md). Dedicated registration mailer only, local array sandbox unchanged. Real account, DNS, credentials, production intake and HTTPS confirmation pending. Execution NOT RUN at owner request. No merge or deployment.


### 2026-12-24 · v17 LIS M2 local simulation

Owner deferred mail integration until the domain is available. [Manager registry and catalog handoff](docs/architecture/LIS_M2_LOCAL.md). Local numbered scenarios only, per-lab price and turnaround versioning. No real identity schema or clinical workflow. All v17 checks NOT RUN by request. S0, ADR 0002 and protected reviews pending. No production change.


### 2026-12-26 · v18 reception and orders

[Local simulation handoff](docs/architecture/LIS_RECEPTION_V18.md). Synthetic reception, order revisions and history, FIFO within urgency, printable slips. Tests deferred by owner, NOT RUN. No real patient identity schema or clinical authorization. Mail activation deferred.


### 2026-12-26 · v19 LIS

[Local simulation handoff](docs/architecture/LIS_LABELS_V19.md). Number-only demo files, reception roles, sample tracking and Code 39. Execution NOT RUN by request. No real patient schema or clinical approval.
