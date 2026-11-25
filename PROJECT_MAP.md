# LI-system — Living Project Map

Last updated: 2026-11-14. Current implementation: non-clinical Laravel/PostgreSQL identity and tenant foundation; validation evidence below. No production deployment or clinical certification.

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
