# Application foundation: setup and scope

This implements the non-clinical identity and tenant administration foundation. It does not implement patient registration, clinical records, analyzer integration, or app installers. The independent `website/` marketing source and external hosting are unchanged.

## Implemented paths
Historical baseline paths below coexist with staged changes documented in later sections. Current draft scope, flags and blocked rollout are indexed in [Stage 3 readiness register](../../docs/architecture/STAGE3_H7_READINESS_REGISTER.md); do not treat this guide as approval to deploy or migrate production.
- `/identity`, `/invitation`, `/reset-password`: Arabic Bootstrap RTL account client with local CSS/JS, CSRF and no browser token persistence.
- `POST /api/v1/auth/login`, `/logout`, `/forgot-password`, `/reset-password`.
- `GET /api/v1/auth/csrf`, `/me`; `POST /api/v1/auth/mfa/enroll`, `/confirm`, `/challenge`, `/api/v1/auth/sessions/revoke-all`.
- `POST /api/v1/platform/organizations`: current Super Admin, recent MFA, UUID `request_key`, name and initial-admin email. Idempotent by actor/key; changed payload with same key returns 409.
- `POST /api/v1/invitations/register`: possession of recipient-bound emailed token creates a verified account; it grants no membership.
- `POST /api/v1/invitations/accept`: verified account and fresh MFA; consumes token once and activates membership.
- `GET /api/v1/organizations/{organization}`: authorized administrative metadata only.
- `POST /api/v1/organizations/{organization}/invitations`: tenant admin can invite only the delegable `staff` role.
- `DELETE /api/v1/organizations/{organization}/memberships/{membership}`: tenant-scoped staff suspension/revocation; admin removal is denied.

Administrative roles grant no clinical access. Initial roles are deliberately limited to organization metadata and staff administration. No generic role-writing or platform-role API exists. Ownership transfer, extra organization administrators, break-glass, full loss of MFA/recovery codes, and clinical roles require separately reviewed workflows.

## Reproducible setup
1. Install PHP 8.3+ with PDO PostgreSQL, mbstring, XML, curl, fileinfo, openssl and Composer 2; PostgreSQL 16+.
2. In `backend/`, run `composer install` (use `--no-dev --classmap-authoritative` for a reviewed deployment). The committed lockfile is authoritative; do not run `composer update` during deployment.
3. Copy `.env.example` to `.env`; generate a unique `APP_KEY` using `php artisan key:generate`. Keep it outside git and back it up securely; it encrypts MFA secrets, sessions and notification payloads.
4. Set `APP_URL` and `FRONTEND_URL` to the same trusted HTTPS backend origin. Configure and verify SMTP, TLS roots, sender address, and database credentials. Production rejects debug mode, insecure cookies, non-database sessions/cache, non-verifying PostgreSQL TLS, and privileged database roles. For disposable local testing only, use `APP_ENV=local`, `DB_SSLMODE=disable`, and `SESSION_SECURE_COOKIE=false`.
5. Apply `php artisan migrate --force` with a **separate trusted migration owner**, not `li_app`. The new migration extends the earlier schema; it does not erase existing tables. Test existing datasets and uniqueness conflicts before deployment.
6. Create `li_app LOGIN NOSUPERUSER NOBYPASSRLS` with a secret-manager password, no inherited owner/privileged role memberships. As schema owner, run `psql ... -f scripts/database/grant_runtime.sql` from repository root. This grants explicit table privileges and bounded database/lock timeouts.
7. Run `php artisan identity:bootstrap operator@example.com` with separate trusted credentials. It prompts for a password and verified ownership, serializes bootstrap, and refuses if a Super Admin already exists. Immediately remove these credentials from the web environment. Runtime credentials cannot write platform roles.
8. Start the application behind HTTPS with document root `backend/public`. Sign in at `/identity`, enroll an authenticator, and securely store the one-time recovery codes. TOTP is the implemented fallback; phishing-resistant passkeys are not implemented.
9. Supervise `php artisan identity:deliver-recovery --limit=50` and `php artisan identity:deliver-invitations ORGANIZATION_ULID --limit=50` periodically. The latter must be scheduled for each provisioned organization. Both use restricted runtime credentials, bounded batches, encrypted payloads and five attempts. Alert on exhausted/stale rows and delivery failures; they are not silently considered sent. Delivery is at-least-once, so duplicate messages after a crash are possible; token redemption is single-use.

## Security behavior
- Argon2id password hashing; account/IP throttles; no public unrestricted registration or persistent remember-me login.
- Secure/HttpOnly/SameSite=Strict encrypted database sessions, 30-minute idle lifetime and 8-hour absolute limit; ID rotation after login/MFA.
- Security-version/status revalidation on requests and again under identity locks for privileged transactions. Password reset invalidates other sessions. Logout invalidates locally even if auditing fails.
- TOTP secrets encrypted; enrollment requires password and expires after five minutes. Confirmed factors cannot be overwritten through enrollment. TOTP steps cannot be replayed. Recovery codes have 128 bits of random entropy, are stored as SHA-256 hashes, and are consumed under a row lock.
- Real-schema FORCE RLS covers tenant IAM tables, organizations, role permissions and invitation outbox; composite FK prevents assigning another tenant's role. Global identities and platform grants are intentionally separate.
- Candidate organization IDs never authorize access. Permission checks and tenant operations share one transaction/connection. Custom PostgreSQL GUCs are defense in depth, not protection against arbitrary SQL execution.
- Audit writes contain event identifiers/opaque actor and target IDs, no credentials. Runtime has INSERT-only audit access; update/delete/truncate trigger rejects mutations. This is append-only at the application role, **not** external immutable/WORM audit storage or proof against the database owner.
- CSRF remains enabled in tests and production. Account pages use local assets and CSP; no PHI is exposed.


## Inactive Keycloak native identity mapping (review pending)
The `oidc_subject_links` table links an exact trusted issuer and opaque Keycloak `sub` to an **already provisioned** local user. It is owner-managed; the restricted `li_app` role receives **SELECT only**. Duplicate issuer/subject or issuer/user mappings are rejected by unique constraints. Links carry a local `security_version` snapshot and explicit revocation timestamp. The `OidcLocalIdentityResolver` prototype retrieves JWKS only from server-configured HTTPS Keycloak trust policy, verifies the access-token signature/issuer/audience before lookup, then requires an unrevoked link, active local user and matching security version. Native identity resolution explicitly denies platform Super Admin accounts. JWT email, tenant IDs, roles and permissions are never used as authorization grants.

**Not activated:** no bearer middleware, API endpoint, mobile login or automatic link/user provisioning is enabled. A privileged, audited subject-link enrollment/relink/revocation workflow and Keycloak identity-proofing policy must be approved before issuing links. The handwritten signature verifier has been replaced with pinned firebase/php-jwt v7.2.1; the library and its integration still require independent security review, Keycloak token-profile/client binding, JWKS caching/key rotation and network egress protection before production enablement. The resolver reads the link with SELECT-only privileges; this does not lock revocation or protect later operations from a race. Privileged tenant operations must revalidate the link and identity under an approved revocation-safe authorization transaction before native bearer routes are activated. Never grant table INSERT/UPDATE/DELETE to the runtime role. These tests use synthetic users and offline-generated RSA fixtures.

## Inactive OIDC identity revocation primitive (review pending)
`OidcSubjectLinkRevocation` is an owner-connection-only internal primitive, **not an HTTP endpoint, Artisan command, or supported operator workflow**. It checks that the supplied operator still has an active local platform Super Admin grant, but callers must still independently authenticate the operator and establish step-up/dual-control approval; passing a `User` object is **not** authentication. It locks the linked user before changing its link, sets `revoked_at`, increments `users.security_version` to invalidate browser sessions and stale native identity snapshots, and inserts a redacted `oidc.subject_unlinked` audit record in one owner transaction. Repeating a completed revocation returns `false` without another increment or audit event. A revoked mapping cannot be reused via a new insert because the issuer/user and issuer/subject uniqueness constraints deliberately require a separately reviewed recovery/migration process.

New tests verify actual signed tokens for the target subject, revoked and suspended identities, stale versions, platform-admin prohibition, owner revocation, audit, idempotency, session invalidation, and database denial of runtime mapping writes. **Link revocation does not make native bearer authentication operational.** Identity mapping enrollment, verified proof of Keycloak account control, authenticated approvals, dual review, independent JOSE integration review, JWKS egress and caching, and revocation-safe tenant authorization remain gates before production activation. Existing sessions are revalidated on subsequent requests; do not treat the disconnected prototype resolver's result as a long-lived permission grant.

## Inactive native access-token client binding (review pending)
`KeycloakNativeTokenProfile` requires a signed Keycloak access-token claim `typ=Bearer`, a bounded nonempty `jti`, a signed `azp` exactly matching a separately reviewed public Android/iOS/desktop client ID, and matching optional `client_id` when present. Configure `LI_KEYCLOAK_NATIVE_CLIENT_IDS` as a comma-delimited list of exact IDs alongside the HTTPS issuer, JWKS URL and API audience; blank is the safe default and refuses all native identity resolution before any JWKS fetch. This checks the token's origin/client only; local roles, permissions, tenant membership, MFA and PostgreSQL RLS are still separate mandatory checks. The actual client identities and Keycloak access-token profile have not been deployed or tested against a live realm, and no native bearer API route is exposed.

## Inactive native-to-tenant transaction bridge (review pending)
`NativeTenantAccess::run(token, serverControlledKeycloakTrustPolicy, now, organizationId, permission, operation)` is the internal path connecting a verified Keycloak token to **existing** `TenantAccess` authorization, not a public API route. It verifies signature, trusted issuer/audience, approved native client and an existing user link first, then opens the existing FORCE-RLS PostgreSQL tenant transaction. The local `User` status/security version is revalidated with a shared row lock, and organization/module/membership/permission checks use current database state. Before the caller's operation executes, it rechecks the exact original subject-link ID, issuer, subject, local user, security version, revoked timestamp and platform-role exclusion. JWT tenant, organization, role and permission claims are ignored. Database transactions are never held open during JWKS network requests. This makes user-link revocation serialize with authorized tenant operations **when the owner revocation primitive increments security_version and locks the same user**.

This is a testable integration boundary only; it is **not** live native authentication, a clinical or PHI endpoint, an authenticated UI, or a general-purpose session guarantee. No native bearer middleware is registered. Keycloak staging deployment and verified subject enrollment, native PKCE login and secure token/refresh storage, JWKS SSRF egress restrictions/caching/rotation, required native MFA/assurance, revocation of tokens independently of local links, an approved operator lifecycle, independent security review and native end-to-end client tests are still required before any native endpoint can be exposed. Browser auth and Super Admin web routes remain unchanged.

## Native read-only HTTP API pilot (disabled by default)
Added `GET /api/v1/native/organizations/{organization}` as a **non-clinical** bearer-only organization metadata route. The route uses the same current tenant membership/permission checks and FORCE-RLS transaction as the existing browser controller, including live issuer+subject link and local security-version revalidation. Its only permitted output is `id`, `display_name`, `type` and `status`; no patient/clinical records, platform provisioning, mutation routes or token details are returned. It does not authenticate Laravel browser cookies or expose a JWT to the browser, and it limits anonymous attempts by IP. The existing browser session/CSRF endpoints remain unchanged.

The flag `LI_NATIVE_API_ENABLED=false` is **mandatory for current deployments**. The route returns 404 while off; if the flag is enabled without an explicit `LI_KEYCLOAK_REQUIRED_MFA_ACR` and server-controlled HTTPS realm/audience/JWKS URL plus native public-client allowlist, it fails closed with 503. A signed valid access token must carry the configured exact Keycloak `acr` plus a signed `amr` containing `otp` or `webauthn`; this does not establish Keycloak actually enforces those values without independently validated realm authentication-flow policies and mapping. Missing or invalid bearer credentials fail with 401. Forged tenant or role claims grant nothing. Failed permissions return 403. All backend and native integration tests use synthetic keys and database users, not real clinical data.

**Do not enable the flag in a real environment yet.** This is a feature-gated HTTP integration pilot, not a completed production native login flow. Before approval: run an actual isolated TLS staging Keycloak realm with registered Android/iOS/Tauri public clients, proofed local link enrollment, MFA flow and token claim verification; implement trusted JWKS caching/key rotation and DNS/egress SSRF prevention, operational token refresh/rotation and logout, native PKCE clients with secure OS storage, production rate limits/monitoring, and independently review threat model and test results. Never configure a merely cosmetic `acr` mapper without server-enforced MFA.

## Native JWKS bounded fetch/cache and IP pin (review pending)
When the native HTTP API flag is enabled, the trusted Keycloak JWKS endpoint **must** match `LI_KEYCLOAK_JWKS_URL` exactly and `LI_KEYCLOAK_JWKS_PINNED_IPV4` must identify a separately reviewed **public IPv4** egress destination. The native HTTP controller refuses invalid, private, local, link-local or missing pins with 503 before any JWKS request. The JWKS fetcher also checks the exact endpoint, requires the PHP cURL handler, disables HTTP proxies and redirects, pins the TLS destination using cURL `CURLOPT_RESOLVE` while keeping the original HTTPS hostname and certificate validation, and bounds connect/total timeouts. Response streaming reads at most 64 KiB plus one byte, accepts only a bounded JSON JWK set, and fails closed on retrieval errors. A 60-second shared cache with an atomic database-backed refresh lock prevents per-request issuer traffic and unbounded concurrent refresh; expired signing keys are not served on refresh failure.

This is **defense in depth, not a substitute for network egress firewall/DNS policies**. Operations must restrict outbound traffic to reviewed destinations, verify HTTPS certificates and the pinned public IP, track legitimate Keycloak address changes/key rotations, and monitor Keycloak/JWKS errors. Key rotation may temporarily reject fresh tokens for up to the short cache TTL until the current signing keys are refreshed; do not silently use stale keys or broaden trust. The sample `.env.example` intentionally leaves the pin empty, and `LI_NATIVE_API_ENABLED=false` remains required for current deployments. Tests use a synthetic pinned example address and HTTP fakes; no real Keycloak endpoint or egress firewall was deployed.

## Validation
`composer validate --strict --no-check-publish`, `composer audit --locked`, `vendor/bin/phpstan analyse`, `vendor/bin/phpunit`.

Tests require a migrated disposable `li_test` database, restricted `li_app` runtime credentials, and separate `TEST_OWNER_USERNAME`/`TEST_OWNER_PASSWORD` for fixtures. Never point test credentials at production. `.github/workflows/application-foundation.yml` reproduces schema migration, explicit grants, HTTP/security regressions and a physical recovery drill.

`python scripts/reliability/pitr_drill.py` creates its **own temporary clusters** using PostgreSQL binaries. It verifies physical backup, WAL archiving, recovery to a named point, exclusion of post-target writes and preserved RLS. It does not configure production backups or measure production-scale RTO/RPO.

## Release/rollback boundaries
No production deployment has occurred. Before real use: configure external TLS, SMTP, worker supervision, encrypted immutable offsite physical/WAL backups, key custody, monitoring and alerts; run a restore and fenced failover drill on the selected infrastructure; establish protected branches/CODEOWNERS and accountable clinical/privacy/security approval. GitHub previously reported plan restrictions for protections on this private repository; no billing or visibility change was made.

The migration is forward-only. Do not drop identity/audit tables to roll back. Roll back application traffic only to a schema-compatible build, or use an approved tested backup/restore plan. No production RTO/RPO or high-availability claim is made.

## Staged web login realm separation (ADR 0004, stage 3 increment B)

Keep `LI_WEB_REALM_SEPARATION_ENABLED=false` until reviewed coordinated cutover. In enabled mode, the existing `POST /api/v1/auth/login` accepts only identities with no present or historical Super Admin assignment, and `POST /api/v1/platform/auth/login` accepts only active Super Admin assignments. The selected realm comes from the server route; role/realm fields from clients are prohibited. The new platform endpoint returns 404 when disabled. Both entry points reuse password verification, audit, CSRF and the same account/IP login throttles. Successful login clears prior session state, rotates the session, and starts without MFA assurance. Shared identity/MFA/recovery infrastructure remains; this is logical server-side separation within one browser session guard, not distinct identity stores or separate cookies. Protected routes recheck role assignment and session realm; platform provisioning requires platform realm plus existing MFA/step-up and service authorization. Organization actions require organization realm plus existing authorization and RLS. A historically revoked platform identity is not automatically converted into a tenant account (conservative design pending owner review). Ordinary accounts still require the existing membership and permission checks for operations. Role changes must follow the existing trusted administrative boundary; review serialization of future role writes with identity security-version revocation before enabling this mode.

The static unified landing does not expose a privileged link or enable any login form. Separate privileged UI, realm-aware recovery design, session/account lifecycle review, native-scope review, browser verification and independent security approval remain blockers for activation. No schema, grants, RLS, dependencies, PHI or production changes. On cutover existing sessions without a realm fail closed; rollback to disabled mode invalidates realm-tagged sessions on subsequent protected requests. Coordinate deployment and config cache across every instance; do not switch modes in a mixed fleet. Disabling restores the explicitly legacy shared-auth behavior, not the desired final separation. No production flag activation performed. Seven new PHPUnit cases in FoundationTest cover feature-off compatibility, wrong realm/client override, CSRF and MFA reset, protected route boundaries, legacy sessions/revoked platform identities, promotion of an ordinary account, and rollback. New tests, PHPStan, browser and CI results pending at time of writing. Designated security review required.

## Stage 3 staged public landing
GET / is a fixed Arabic RTL public landing (local /landing/styles.css). Login and registration controls remain disabled; the legacy identity and recovery URLs remain unchanged. The privileged realm flag remains false in deployments pending review. No production cutover or new data access. See apps/web/README.md and the feature impact record. Tests NOT RUN.

## Account form transport hardening (E1)
Legacy and platform account forms use fixed POST actions with CSRF and initially disabled submit buttons; JavaScript installs handlers before enabling. No-JS shows a notice. Existing API, recovery and realm policy unchanged; public landing login remains disabled. NOT RUN; no production cutover.

## E2a password recovery eligibility
Redemption requires active identity under the existing transaction lock; successful reset clears pending MFA enrollment but preserves confirmed MFA and recovery codes. Existing shared broker and links remain compatible; separate realm recovery and cutover require review. No new routes or schema. Tests NOT RUN.

## E2c3a scoped recovery pilot
Four POST scoped-recovery request/reset endpoints are gated to testing with explicit test config and realm flag; default off. Separate owner-only encrypted request queue; no mail worker yet. Legacy recovery unchanged, no runtime access grants. Never deploy owner credentials to HTTP runtime. NOT RUN.

## E2c3b scoped recovery worker
Test-only identity:deliver-scoped-recovery command uses bounded queue preparation, claim, retry and cleanup, with array-only synthetic email and fixed HTTPS origin. Default disabled; no SMTP or runtime grants. Test links target future reset pages. Tests NOT RUN; never use owner connection in production HTTP/worker deployment.

## E2d scoped recovery pages
Testing-only request/reset pages at /recovery/request, /recovery/reset and corresponding /platform/recovery paths. Default off; no public links. Local JavaScript removes fragment before submission and uses fixed same-realm API, fresh CSRF and no token storage. HTTP tests added, NOT RUN. Browser verification pending; legacy recovery remains available.

## E3a unified test pilot
The explicit testing-only ScopedRecoveryPilot gate enables ordinary landing login and same-realm recovery navigation, blocks legacy request/reset/page/worker only while pilot active. Legacy rows retained; disabling pilot is not a production-safe cutover rollback. Real transition requires approved drain/invalidation, operator recovery, grants, SMTP, concurrency and verification. NOT RUN.

## E3b synthetic recovery transition
Test-only ScopedRecoveryTransition is gated by the pilot, separate explicit configuration and li_test database name; no HTTP/CLI entry point. Both transitions invalidate both queues/token stores atomically after externally ensured process quiescence. Never run on real data. Procedure and production blockers in docs/architecture/STAGE3_RECOVERY_TRANSITION_RUNBOOK.md. NOT RUN.

## E3c integration review
Malformed limiter inputs guarded, durable synthetic delivery lease/token rechecked, dashboard link waits for recovery-code acknowledgment. See docs/architecture/STAGE3_INTEGRATION_REVIEW.md for unresolved release gates. Tests NOT RUN; no production changes.

## H1a identity hardening
Platform grants/revocations/restorations and user status transitions advance security_version; history cannot be deleted or truncated through normal DML. Existing platform snapshots invalidated when migration is applied; not applied yet. Fresh login/MFA required. No runtime grant change. NOT RUN. See docs/architecture/STAGE3_H1_IDENTITY_HARDENING.md.

## H1b credential lifecycle
Email/verification/password hash/confirmed MFA changes advance security_version and clear unfinished enrollment; session-bound pending setup and exact version capture under lock. Conservative password rehash revokes old sessions. Legacy broker still unbound, H4 pending. Migration not applied, tests NOT RUN.

## H2a runtime identity grants
After complete migrations, reviewed grant script replaces users table-wide INSERT/UPDATE with explicit columns, leaving status, email changes, verification changes and recovery_generation owner/trigger-controlled. Registration uses default status/counters. Existing authentication writes and SELECT retained; scoped tables explicitly denied. Grant script not executed; effective privilege checks and isolated recovery role design pending.

## H2b runtime catalog boundary
Production SafeRuntime checks current connection effective privileges and FORCE RLS flags with one fixed catalog query. Requires completed schema and restricted login without role memberships; failed check returns 503. No recovery role or grants introduced. Performance and real privilege tests NOT RUN; see docs/architecture/STAGE3_H2_EFFECTIVE_BOUNDARY.md.

## H2c1 recovery workload contract
Synthetic ACL fixture in tests/Support/scoped_recovery_role_fixture.sql defines distinct NOLOGIN intake/worker/redeem roles only inside a disposable rollback-only test. No runtime wiring or permissions applied. Existing ORM locking needs a reviewed narrow interface, not wider credentials. See docs/architecture/STAGE3_H2_RECOVERY_ROLE_CONTRACT.md; NOT RUN.

## H2c2 platform role lifecycle
Bootstrap refuses any existing platform role history, even when all roles are revoked. Synthetic-only internal PlatformRoleLifecycle rehearses existing assignment revoke/restore, current operator check, ordered locks, session invalidation and atomic audit; no endpoint or new grant. See docs/architecture/STAGE3_H2_ADMINISTRATIVE_AUDIT.md. NOT RUN; production approval/recovery remains blocked.

## H3a recovery expiry/cleanup
Scoped pilot rechecks expiry after validation, ignores expired acknowledgements, skips up to ten invalid ready rows per claim and cleans expired tokens in bounded batches using SKIP LOCKED. Existing array-only transport and default-off policy unchanged. No cleanup or tests run; see docs/architecture/STAGE3_H3_RECOVERY_RELIABILITY.md.

## H3b recovery failure rehearsal
Two-connection PostgreSQL regression and mock array-mail retry regression added; synthetic sender uses reserved example.test. No real crash/failover or SMTP evidence; tests NOT RUN. See docs/architecture/STAGE3_H3_CONCURRENCY_FAILURE.md.

## H4a mode/epoch rehearsal
Private recovery_mode_state and synthetic RecoveryModeFence compare-and-swap transition model stale-process rejection with both-store invalidation. No runtime read/write access. Existing endpoints and workers are not wired to it yet; see docs/architecture/STAGE3_H4_MODE_FENCE.md. NOT RUN.

## H4b1 scoped fence integration
Explicit synthetic process epoch gates scoped DB operations under state lock, generic 503 on mismatch. Legacy HTTP mutations/delivery blocked during rehearsal. No production wiring, grants or mail. H4b2 legacy lifecycle and transition concurrency pending; NOT RUN.

## H4b2 legacy token binding
New legacy broker tokens bind identity/version/generation at insertion; HTTP validates binding before existing broker reset. Unbound historical links rejected after coordinated rollout. Restricted broker writes and update rejection trigger; no production application. Delayed legacy queue and concurrent transition review pending. NOT RUN.

## H4c1 transition regressions
Two synthetic PostgreSQL tests cover lock timeout and atomic audit failure rollback. Corrected unapplied H4b2 trigger SQL delimiter. Legacy queue lifecycle remains H4c2; see docs/architecture/STAGE3_H4_TRANSITION_REGRESSIONS.md. NOT RUN.

## H4c2 legacy queue lifecycle
Encrypted identity snapshot, 30-minute age, durable broker preparation, lease and retry; existing notification outside transaction. Coordinated migration/deployment required; old payloads rejected, no grants added. NOT RUN. See docs/architecture/STAGE3_H4_LEGACY_QUEUE_ISOLATION.md.

## H5a full-factor loss
Fresh enrollment and confirmation reject existing confirmed secret or timestamp; privileged guard requires confirmed secret. Full-loss policy proposed separately; no reset route, CLI or grant. See docs/architecture/STAGE3_H5_FULL_FACTOR_RECOVERY_DESIGN.md. NOT RUN.

## H5b inactive recovery case storage
Private immutable case/decision records only; no runtime grants or full-factor recovery execution. Structural checks do not prove authorized independent verification. See docs/architecture/STAGE3_H5_RECOVERY_CASE_STORAGE.md. NOT RUN; authority and replacement policy pending.

## H6a API contract
Internal packages/contracts/openapi.yaml 0.2.0 documents browser IAM/platform provisioning, including synthetic scoped recovery and correct logout status. Not complete invitation/tenant/native contract; no production activation. See docs/architecture/STAGE3_H6_API_CONTRACT.md. NOT RUN.

## H6b browser regression
Separate test-only seed, loopback realm-enabled li_app server, Playwright checks; scoped pilot disabled, no owner HTTP connection. See docs/architecture/STAGE3_H6_BROWSER_REALM_COVERAGE.md. NOT RUN; enabled scoped browser coverage pending.

## H7 readiness handoff
Stage 3 draft is blocked for merge/activation. Default realm/native flags remain false; test-only flags remain false and epoch null. No executable full-factor recovery, operational dashboard, public self-registration or subscription implementation. All required verification and independent approval outstanding; see docs/architecture/STAGE3_H7_READINESS_REGISTER.md. No runtime or configuration changes in H7.

## H8a source review
Lower-case ULID compatibility and malformed/foreign scoped hash rejection; test fixture rate-limit conflict corrected, legacy delivery assertions strengthened. No flag, migration, grant or production change. See docs/architecture/STAGE3_H8A_SOURCE_REVIEW.md. NOT RUN.

## H8b database boundary review
Runtime guard checks destructive privilege drift, expected tenant policy shape and required trigger metadata; positive identity version CHECK staged. No policy definition or new grant. See docs/architecture/STAGE3_H8B_DATABASE_BOUNDARY_REVIEW.md. NOT RUN; review and measure before use.

## H8c verification handoff
See docs/architecture/STAGE3_H8C_VERIFICATION_HANDOFF.md for ordered exact-head evidence gates and disposable browser harness changes. All execution NOT RUN; H5c and release blocked. Do not use this as deployment authorization.

### Invitation mail: unresolved delivery attempts

The invitation worker commits a tenant-scoped claim before handing a message to the mailer and releases the database lock before transport. If preparation fails before transport can run, the worker keeps the bounded five-minute retry. An unconfirmed send or interrupted worker leaves the claim in place, so the next worker never replays that outbox entry. The command emits a generic warning for claims older than one minute. Treat this as an observed reconciliation condition, not proof of delivery or a resend signal. Do not clear unresolved claims to retry blindly. Before activating this worker, establish a provider-side acknowledgement and restricted reconciliation procedure; otherwise leave uncertain attempts held. No migration or command reconnects an old invitation or sends retrospectively.

Rollout: pause old invitation workers, add the new column, and start only the new worker version. Never restart workers that ignore the delivery claim after the new worker has begun; doing so can resend held messages. Preserve unresolved states if pausing or moving forward with a repair. No exactly-once guarantee is made.

**Read-only reconciliation:** an authorized operations user can run
`php artisan identity:review-invitation-deliveries <organization-ulid> --limit=50`
from the restricted worker environment. The report lists the oldest unresolved
claims over one minute old for that tenant. The default page size is 50 (maximum
100); for another page, run the same command for the same organization with
`--after='<Next cursor value>'`. Each page continues after the last claim time and
row, even if that row was closed between pages. The opaque cursor is bound to
the organization and is not a provider reference or authorization credential.
Restart from page one after key rotation or to refresh the live view; pages do
not form a snapshot. Between pages, resolved holds can disappear and new holds
can appear. The report prints only delivery reference, start time, attempt
count, and an opaque cursor when more results exist. It never decrypts the
queue or retries a message. New attempts carry the stored opaque header `X-LI-Delivery-Reference`
through confirmed pre-transport retries. Use that value for provider-side lookup
only after verifying that the chosen provider preserves it and makes it
searchable. A `legacy:<id>` reference is an internal queue handle only and is
not searchable with the provider. A missing provider match never proves that
a message was unsent. Keep report output out of public logs.

**Terminal closure rehearsal:** after pausing and draining invitation workers,
use an authorized, individually logged operator session on isolated staging
with the restricted runtime database role and synthetic records. Opt in via
`MAIL_INVITATION_HOLD_CLOSURE=true`, which is off by default and ignored in
production. Run `php artisan identity:close-invitation-hold <organization-ulid> <reference>`
and confirm interactively. Do not schedule it. The command closes exactly one
tenant-scoped hold at least one minute old, only if its matching invitation is
expired, revoked or consumed. Active or unmatched invitations, fresh holds and
ambiguous references are rejected. No provider response is used as permission
to change state. The command does not send mail, mint a replacement, change the
invitation, or assert whether mail was delivered.

The queue payload is redacted and the hold is marked discarded in the same
transaction as an append-only audit entry. It retains the delivery reference,
claim time and attempt count. The audit event records tenant and queue row, not
recipient, token or a claimed application user. Correlate it with the trusted
operator session log; do not put credentials or mail bodies in that log.
Repeating the command makes no further change. There are no new grants,
migrations or web routes. Roll back by disabling the flag or removing the
command; do not undo redaction, clear holds for retry or start old workers.
Stage-only rehearsal does not approve a production operator workflow.

### Postmark Sandbox candidate for invitation reconciliation

The standard SMTP and generic correlation header are unchanged. The optional
Postmark metadata header is off by default and can run only in staging or
tests. The application will not use it in production even if configured.
The header contains the same random reference only (no recipient, tenant ID
or invite token). The optional path requests no link or open tracking so an invitation link
is not routed through tracking. Turn both off at the Sandbox server as well;
server-level open tracking can override a per-message opt-out. This code does not create a
provider account, configure SMTP, call the provider API, or change held rows.

For a separately authorized provider rehearsal, use a confirmed **Sandbox**
server, an isolated application and synthetic fixtures only. Set
`MAIL_INVITATION_POSTMARK_METADATA=true` in that staging environment and
configure its sandbox SMTP credentials in the environment's secret store.
After simulating a local acknowledgement interruption, read the held row
with the existing reporting command. Query that sandbox server's outbound
message history by `metadata_li-delivery-ref=<opaque reference>` and compare
the returned message identity and events with the app's report. Never print
credentials, raw message contents or recipient details in run logs. A
sandbox "Delivered" event is synthetic and does not demonstrate receipt in an
inbox. A missing or multiple match, an API failure, or expired history leaves
the app's row held. A confirmed provider match is evidence for manual review,
not permission to replay a message. Do not send clinical mail or live links
until sender, retention, access, and data handling have been approved.

Sources: [Postmark SMTP metadata](https://postmarkapp.com/developer/user-guide/send-email-with-smtp),
[Custom metadata FAQ](https://postmarkapp.com/support/article/1125-custom-metadata-faq),
[Messages API](https://postmarkapp.com/developer/api/messages-api), and
[Sandbox server behavior](https://postmarkapp.com/developer/user-guide/sandbox-mode/server-sandbox-mode).
