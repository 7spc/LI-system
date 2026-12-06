# LI-System — agent handoff and continuation index

Last reviewed: 2026-12-03. Observed continuation baseline: e25836a9485beb96fd5b7cb82e15c51ddeb2d399.
This is the current continuation index on the Stage 3 draft branch, not a release certificate. Git history and source remain authoritative for implemented behavior. Recheck remote branch heads and approvals at the beginning of every task; this snapshot is not a substitute for inspection.

## 1. Read before changing anything
1. [AGENTS.md](AGENTS.md) — engineering constitution and security boundaries.
2. [PROJECT_MAP.md](PROJECT_MAP.md) — living implementation map and chronological increment record.
3. [ADR 0004](docs/decisions/0004-unified-platform-foundation.md) — governing dependency order and BR-001–028 product requirements.
4. [FEATURE_CHECKLIST.md](FEATURE_CHECKLIST.md), [master specification](docs/specifications/Healthcare_Platform_Master_Specification_V1.md), relevant module contracts, current source/migrations/tests and CI.
5. [Readiness register](docs/architecture/STAGE3_H7_READINESS_REGISTER.md), [verification handoff](docs/architecture/STAGE3_H8C_VERIFICATION_HANDOFF.md), [test evidence](docs/quality/TEST_EVIDENCE.md), [traceability](docs/quality/REQUIREMENT_TRACEABILITY.md), [threat model](docs/security/THREAT_MODEL.md).
6. [Stage 4 design](docs/architecture/STAGE4_REGISTRATION_DESIGN.md) and [Stage 4A policy decision packet](docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md) — current planning task, not an implemented API.

## 2. Remote snapshot and branch ownership
| Ref | Observed SHA before this documentation increment | Meaning |
|---|---|---|
| PR #52 | 0ba979a6b8c0a7b97329631914a49a43174eb0b0 | Independent geography change; open, not merged |
| PR #53 | 6d2bd193735d58086ff835fc075554c538406388 | foundation/unified-web-shell, open DRAFT, Stage 3 staged hardening |
| Common PR base | f59d575241e073b9db31799c679af02ad6665e9a | Observed PR base, not a guarantee of latest main |

Do not force push, merge, activate flags or modify production. Do not mix geography into Stage 3 as a shortcut. Keep new Stage 4 runtime changes in a separately reviewable increment on an approved base after dependency gates clear. Planning-only documents may be added here for continuity; do not count them as Stage 4 implementation.

## 3. Where we are
| ADR stage | State | Next action |
|---|---|---|
| 1 Architecture | Requirements recorded; review still required | Follow ADR 0004 |
| 2 Geography | Schema in base; PR #52 partial catalog and benchmark source | Complete authoritative lower-level directory, reconcile provenance, run PostgreSQL measurements and review |
| 3 Unified web | Stage 3 source staged; PR #53 DRAFT; NOT RUN | Resolve remaining security defects, H5c policy/implementation, exact-head verification and independent review |
| 4 Main admin registration | Design started, no runtime implementation | Review proposed identity proof and applicant-state contracts; resolve open decisions |
| 5 Approval/subscriptions | Planned | Atomic activation, entitlement and rank policy; wait for dependencies |
| 6 Local delegation | Planned | Main admin/subadmin/employee rules, deny indirect account creation |
| 7 Audit read boundary | Planned; baseline audit writes exist | Separate bounded authorized read path, audit privileged reads |
| 8 Super Admin dashboard | Placeholder shell staged only | Real metrics/actions after stages 4–7 |
| 9 Lab workflows | Not delivered here | Clinical approvals and safe workflows |
| 10 Patient-only mobile | Planned; native pilot stays disabled | Patient identity and relationship authorization |
| 11 Legacy retirement | Deferred | Verified replacement, compatibility and reviewed rollback |
| 12 Verification | Incremental and final gates open | Exact-head evidence, independent review and explicit approval |

## 4. Durable owner direction
- One web application/domain; public services for lab/pharmacy/doctor, unadvertised server-protected platform login; no public Super Admin registration. Pharmacy/doctor workflows deferred. Mobile patient-only.
- One main admin per independent system, platform approval, local delegation boundaries. Subscription monthly/yearly term selected by platform admin; one active entitlement per system. Expiry blocks administrative operations but must not remove safe access to existing patient results.
- Versioned subscription tiers and configurable features: proposed Bronze/Silver/Gold/Platinum/Diamond, monthly distinct-patient slots, staff/branch limits, add-ons, relevant search placement clearly disclosed as commercial (not clinical quality), explainable usage-based upgrade/keep/downgrade advice. No automatic charge or tier change. Prices, quotas and policy not approved. See [ranking requirements](docs/architecture/SUBSCRIPTION_RANKING_REQUIREMENTS.md).
- PostgreSQL normalized geography, authoritative hierarchy and measured indexing, not separate DBs per governorate. No assumption of complete geographic data or measured capacity.
- Owner-directed temporary pause on test execution/Actions reruns because of reported budget issue. Continue authoring tests, keep checks enabled, record NOT RUN; do not infer budget recovery from date. Confirm current owner authorization before resuming execution. Ordinary pushes may trigger configured workflows; no manual rerun or workflow suppression.
- No release or sensitive merge without required verification/review. No MFA bypass, owner runtime credentials, PHI or real secrets in test fixtures. No user-specific approvals beyond what is recorded.

## 5. Stage 3 source and open risks
Public root and realm-gated sign-in/dashboard shell; IAM credential/session/version triggers; restricted runtime ACL/RLS checks; synthetic scoped recovery and epoch transition; legacy broker binding/durable queue; inactive append-only MFA case storage; internal OpenAPI and browser regressions. These are source changes, not verified results. Read actual implementation and migrations before any dependent edit.

Sole-owner total factor loss follows the [offline operations and rehearsal outline](docs/architecture/STAGE3_SOLE_OWNER_RECOVERY_DRILL.md). The owner decided the policy. A reviewed replacement mechanism and a successful rehearsal are outstanding. Other realms retain their separate recovery gates.
H8 remains blocked: actual migration/grants, PHP/Node/static/security tests, browser, concurrency, backup/restore and performance evidence; independent review and branch protection not verified. Remaining risks include production recovery fencing, least-privilege separate recovery roles, stale scoped intake, inviter lifecycle, policy/function semantic integrity, queue delivery races and full source/contract review. See H7/H8 documents for detail. Do not treat historical PASS results as applying to current head. No patient data or live billing.

## 6. Resume instruction and documentation protocol
Current safe next task: resolve the remaining Stage 4A policy decisions. The laboratory review workflow is owner-approved as recorded in the decision packet. R4-01–08 are proposed in the policy decision packet, with retention, duplicate-facility handling and production parameters still open. Record actual owner decisions with traceable reference; do not infer approval from 'continue'. Then wait for required upstream gates before runtime changes.

For each increment, update this continuation index when the current task, branch, policy or blocker changes; update PROJECT_MAP and relevant traceability, threat, test evidence and architecture documents in the same commit. Add a dated log entry with parent SHA, requirements, scope, files/components, decisions and their approval state, test commands/results or NOT RUN, residual risks, rollback and next safe step. Preserve earlier entries and use Git history for exact committed changes. Use the parent SHA as observed baseline, not a guessed self-referential commit hash. Record only actual test execution. If a change is abandoned or blocked, record that state rather than marking completion.

### Current log
- 2026-11-27 — baseline 0d4444aa0200f99ef935ebec180d61be7e176738: owner asked for durable agent continuity and Stage 4 planning. Added handoff index and linked documentation, drafted BR-005 registration design. Documentation only; no runtime changes, approvals, test run, migration, grant, merge or deployment. Stage 4 implementation blocked on dependency gates and policy decisions. Recheck latest remote head on resume.

- 2026-11-27 — baseline 0693c6f4aba1ad66a487c53b72125002c9b5c75f: Stage 4A.2 proposed R4-01–08 registration policies, synthetic acceptance parameters, applicant/identity/entitlement separation and Stage 5/dashboard handoff. Owner authorized continuation of planning only; policy approval pending. Documentation only; all executable checks NOT RUN, no data/flags/CI/merge/deployment. Next: explicit policy review, then approved upstream gates before 4B. Source revert docs together if needed.

- 2026-12-01 — baseline 6d2bd193735d58086ff835fc075554c538406388: independent H8d source correction for exact lowercase tenant/member ULID handling and strict syntax; four validators aligned, two standalone test suites extended and one real-schema regression authored. See docs/architecture/STAGE3_H8D_TENANT_IDENTIFIER_REVIEW.md. Tests NOT RUN; no schema/grant/flag change, no manual rerun/merge/deployment. Stage 4A policy approval still pending, upstream security gates unchanged; do not infer approval.

## 2026-12-01 — Dashboard session controls

Baseline `df8d7b6b789df33705a87b1c4b2336151e8e099e`. Continuation branch foundation/platform-dashboard-session from PR #53. Own-session UI and sign-out implemented. Stage 4A policy decisions and upstream H5c/H8 gates still pending. No grants, migrations, flags or production changes. Rollback: revert this increment. Verification: NOT RUN.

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


## 2026-12-03 — Staging-only terminal invitation hold closure

Adds an opt-in restricted Artisan command and regressions for expired/revoked
invitation cleanup, tenant isolation, fresh and duplicate holds, repeat closure,
audit/redaction and no mail replay. See [the operations guide](backend/docs/FOUNDATION.md#invitation-mail-unresolved-delivery-attempts).
No schema change, new grants, app-user privilege, provider interaction, mail
replay or production enablement. Prior exact-head CI evidence does not cover
this change. Keep the Stage 3 gates and independent review open.

## 2026-12-03 — Independent-review fixes: session epoch and held report paging

Parent `db1e7131f774f0213294c98c64fa4d3a7410190d` (draft PR #54). A
monotonic PostgreSQL login epoch binds new web sessions to the current mode
generation and rejects old or unstamped sessions. Only the schema owner may
advance the state; the application role can read it. Legacy remains the default.
The held-invitation report now uses an opaque tenant-bound cursor and can move
beyond the first 100 entries even when earlier holds remain open. It stays
read-only. See [web login generations](docs/architecture/STAGE3_WEB_LOGIN_MODE_GENERATIONS.md)
and [the report runbook](backend/docs/FOUNDATION.md#invitation-mail-unresolved-delivery-attempts).

**Populated upgrade rehearsal:** on disposable loopback PostgreSQL 17.12, use
actual `main` `f59d575241e073b9db31799c679af02ad6665e9a` and its four migrations,
then create an active lab membership, pending lab invitation and queued old-format
password recovery request with that code. After applying the candidate migrations,
use the restricted runtime role and in-memory mail. Eleven checks passed: both
baseline fixtures were valid, the platform security version advanced, the active
membership survived, the old invitation and recovery queue entry were retired
without sending, the re-request worked, and the renewed invitation was delivered
once by repeated worker runs and accepted only once. The historical invitation
outbox row was discarded, not marked sent. No SMTP/provider or live data.

Local candidate checks: PHP 8.4.28 syntax and PHPStan passed; PostgreSQL 17.12
(UTC) passed 155 PHPUnit tests with 1,250 assertions. Both repository browser
journeys passed locally with Chromium 156.0.8078.114 and the restricted role.
A first local run using the host-derived PostgreSQL timezone did not match the
UTC CI fixture assumptions in the existing recovery suite; the clean UTC
rerun is the reported result.

This is forward-upgrade evidence, not a populated binary rollback, fleet
transition or restore drill. Keep the invitation-worker stop/drain and owner
session-transition gates, Postmark Sandbox verification, formal CODEOWNERS review
and separate deployment approval open. Do not reuse older binaries against the
upgraded queue/session state.


## 2026-12-05 — Stage 5 local setup continuation

The Stage 5 decision candidate [#61](https://github.com/7spc/LI-system/pull/61)
and trusted activation design [#62](https://github.com/7spc/LI-system/pull/62)
remain distinct. Hussein approved the design for isolated local experimentation
only. Baseline `88c2f83a07b924c5364a2f55b4354d7e5e570640`: the
[setup-proof exchange fixture](tests/verification/stage5-setup/README.md)
passed PostgreSQL and Chromium checks. Do not turn it on in the application.
Next: design and review the restricted context's server-side password and MFA
steps, after reviewing actual IAM enrollment and lifecycle constraints.
The second-lab existing-manager proof, production delivery, operational
membership, and billing commit are not covered by this rehearsal. Full-loss
Super Admin recovery remains deferred.


## 2026-12-05 — Stage 5 isolated password and MFA enrollment

- Baseline `db01094f8dba95e1b060be76c604dcdce4645d2b`.
  [Local rehearsal](tests/verification/stage5-setup/README.md) checks Argon2id
  password setup, encrypted factor seed, five-attempt cap, revocation,
  expiry, concurrency, and database restart. PHP/JS syntax and 36 named
  checks passed, including Chromium 375 px; all data is synthetic.
- No Laravel exposure, real IAM account, mail, subscription, CI, merge,
  or deployment. Revert fixture files and docs together. Next design and
  independently review the atomic handoff from verified setup to operational
  membership and entitlement; existing-manager linkage remains independent.


## 2026-12-05 — Stage 5 atomic simulated activation

- Baseline `3efdad496567f54e705c1d16332806449e476fc8`.
  [Rehearsal](tests/verification/stage5-setup/README.md) now consumes verified
  setup and writes synthetic manager access, subscription start and audit
  together on the primary. 53 checks with PostgreSQL and Chromium passed;
  overlap, audit rollback, restart and lost reply preserve a single start.
- No runtime account, Laravel route, production schema, real email, CI,
  merge or deployment. Revert the fixture change and docs together. Next
  verify existing-manager linkage using the same ordinary identity and fresh
  MFA without changing access to the manager's first laboratory. Real
  membership/entitlement wiring needs independent review.


## 2026-12-05 — Stage 5 existing manager's second laboratory

- Baseline `c9dd2210bcde98d8d65750662a6fa9a398913c5c`.
  [Rehearsal](tests/verification/stage5-setup/README.md) binds the approved
  case to the same ordinary identity and checks the existing factor before
  committing synthetic second-lab access. First-lab permissions, original
  start, password and factor are unchanged. 65 checks passed (HTTP/PG and
  Chromium regression of the new-manager path).
- No Laravel routes/session integration, production data, real mail, hosted
  workflow, merge or deployment. Revert this fixture increment separately.
  Next review the actual Laravel ordinary session/step-up contract against
  the verified fixture before making a disabled integration candidate.


## 2026-12-05 — Stage 5 existing ordinary Laravel session rehearsal

- Baseline `9ce3bfa6a236d4a81316d89518221e69f3656862`.
  [Laravel verification](tests/verification/stage5-setup/README.md#laravel-session-adapter-rehearsal)
  uses the real database-backed web session, CSRF, identity realm, first-lab
  RLS privileges and TOTP before writing the synthetic second-lab receipt.
  One explicit framework test passed with 60 assertions; the standalone
  HTTP and PostgreSQL rehearsal also passed 64 checks without Chromium.
- No public Laravel route, runtime migration, real second-lab grant,
  deployment or merge. Revert the tests and fixture together. Review the
  actual lifecycle/tenant boundaries independently before designing the
  production-owned writer and rollout.


## 2026-12-05 — Stage 5 audited plan handoff

- Baseline `f0b049b367001efb68cabbe50012150c225eaaa9`.
  [Local handoff](tests/verification/stage5-setup/README.md#audited-plan-decision-handoff-on-the-same-database)
  binds activation to a current audited plan and a stable existing-manager
  and first-lab assignment. Laravel passed 88 assertions and the standalone
  flow passed 64 non-browser checks. No browser, hosted CI, or deployment
  was run in this increment.
- The #61 dashboard uses a separate synthetic database and remains
  unmerged. No live registration authority, production grants, sensitive
  data or real email touched. Revert the fixture and docs together;
  review real registration/decision storage before runtime integration.


## Stage 5 — durable approval ledger candidate

- Base `8f95a4f96db4a2f00fe1dfca8ed1dafbe95a2690`.
  [Storage and review contract](docs/architecture/STAGE5_APPROVAL_LEDGER.md)
  and `2026_12_05_000001_create_laboratory_approval_ledger.php` add an isolated
  schema to the normal migrations. Tests run only against local synthetic data.
- No runtime writer or activation binding. Next review Stage 4 evidence and
  an authority-bound writer on the same primary, then the activation adapter.
  Do not promote data from #61's separate database, widen database grants,
  revive super-admin recovery, merge, or deploy from this evidence.


## Stage 4/5 — approval writer source review

- Ledger baseline `f013389d438d413a5eca555d45dbe62b068a1452`.
  [Review findings](docs/architecture/STAGE5_REVIEWER_WRITE_INTEGRATION.md)
  separate the missing Stage 4 evidence, the authority transaction, MFA
  method policy and matching licence/issuer concurrency. No production work.
- Advance same-primary private registration review storage before wiring
  the ledger to any dashboard action. Do not activate, import synthetic
  cases, widen grants or silently change login and recovery behavior.


## Stage 4 — private review evidence storage

- Base `0bf73aa0052839d05208104bbf91ce9fcd2be7ac`.
  [Storage contract](docs/architecture/STAGE4_REVIEW_EVIDENCE_STORAGE.md).
  The local migration stores separate review references and enforces
  geography parents, monotonic revisions and sticky recorded holds.
- Next: trusted evidence producer and exact approved-revision linkage, then
  review scoped writer authority. A complete projection is not approval;
  no runtime privileges, data imports, or activation added.


## Stage 5 — exact review evidence binding

- Base `fee9f5d8868b6427513f462a2fe5608870cef1f3`.
  [Approval evidence contract](docs/architecture/STAGE5_APPROVAL_EVIDENCE_BINDING.md):
  new approvals require the current complete per-case evidence revision;
  stale historic decisions are preserved but not usable.
- Next review trusted event production and reviewer authority before any
  dashboard write. The owner-only diagnostic is not a runtime authorization API.
