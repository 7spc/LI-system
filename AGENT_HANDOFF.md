# LI-System — agent handoff and continuation index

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

Last reviewed: 2026-12-03. Observed continuation baseline: e25836a9485beb96fd5b7cb82e15c51ddeb2d399.
This is the current continuation index on the Stage 3 draft branch, not a release certificate. Git history and source remain authoritative for implemented behavior. Recheck remote branch heads and approvals at the beginning of every task; this snapshot is not a substitute for inspection.

## 2026-12-08 — Mobile Postmark Sandbox handoff proposal

Standalone verification workflow for the reviewed `467e016c` laboratory
candidate. No feature or infrastructure change. See the
[secret setup and one-run procedure](docs/architecture/LABORATORY_SANDBOX_GITHUB_RUNBOOK.md).
Manual dispatch and the protected environment require independent approval;
do not create a token before the workflow and boundary are verified.
Provider verification is NOT RUN until the authorized one-run job actually passes.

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


## 2026-12-06 — bounded Stage 4/5 storage merge-review candidate

- Main base `63450eb0bd5f2a74ab42d697a131ac2cc69215ac`.
  [Review scope and exact checks](docs/architecture/LABORATORY_APPROVAL_STORAGE_CANDIDATE.md).
  Only three storage migrations, selected tests and a standalone verification
  runner; no setup/IAM prototype, altered runtime grants or activation.
- Independent review and current protected checks still required. The owner
  wants progress to the merge stage; no approval to bypass CI/budget or
  deploy. Trusted intake and a scoped reviewer writer remain separate.

## 2026-12-08 — Actual dashboard read boundary (default off)

Base `2c1bf72af71187626e3cbdbc56a61845e7d8caf6` (merged storage-only #63).
[Read-boundary contract and rollout gates](docs/architecture/LABORATORY_REVIEW_QUEUE_BOUNDARY.md).
The Arabic platform dashboard now has an opt-in read-only queue on actual
review-evidence storage. The session and MFA checks, audited SQL projection,
and paginated view are app code; only synthetic seed and temporary grant are tests.
No change enabling production. See test evidence and validate the exact head.
Next: scoped trusted intake/review writers, independent review, then candidate-wide tests.

## 2026-12-08 — Synthetic intake and confirmation on the app routes

Parent `500cf29b81ff0e76c7888e625abbd04fd44023c5`. [Scope, boundary and
rollback](docs/architecture/LABORATORY_CONFIRMATION_PILOT.md).
The Laravel app now joins synthetic intake, array-mail issuance and explicit
confirmation to the same normal platform queue. Kept staging/production and
actual approval/setup disabled. Next: connect licence/authority review and
the audited approval decision through a separate write capability,
without reusing the earlier test-only reviewer grants.

## 2026-12-08 — Bounded merge-review candidate for registration-to-approval

Parent `ede9cf85703c04182e3cd2dca6c960029ed36bc5`.
[Merge scope and remaining gates](docs/architecture/LABORATORY_REGISTRATION_MERGE_CANDIDATE.md).
Added normal dashboard read/approval screen and fresh-MFA, exact-revision,
audited decision. Evidence is separately seeded for local tests; no live writer,
notification, activation, subscription start, or runtime grants. Protected
checks and accountable independent review precede merge.

## 2026-12-08 — Scoped reviewer evidence and duplicate hold

Branch from merged #64 `6456c64e6ab9f5e70f09baeb39a66727b6d521f1`.
[Reviewer contract and release gates](docs/architecture/LABORATORY_EVIDENCE_MATCHING_PILOT.md).
Added two explicit manual attestations and same-issuer licence matching to the
ordinary app review page; latest evidence and matcher are recorded together.
No production grants, authoritative issuers, active mail, or subscriptions.
Before staging, verify real issuer provenance and evidence workflow and wire
trusted manager setup/activation to the immutable approved decision.

## 2026-12-08 — Private setup ticket (no delivery or redemption)

Parent `fe00d63a4bdad9318e86115369b65b909021a0e6`. The separate manager
setup issuer can prepare one expiring ticket only from the current approved
evidence plus its matching claim. The normal web role has no grant.
[Binding and next gates](docs/architecture/LABORATORY_MANAGER_SETUP_TICKET.md).
No change to accounts, lab membership, mail or subscriptions.

## 2026-12-08 — New-manager ticket redemption (loopback only)

Parent `5cd0d505da788c0d2bb7ea0c3ebd615cd5e2da35`. The Laravel setup page
redeems a synthetic ticket only on an explicit CSRF-protected POST. The
database rechecks current approved evidence and exact verified recipient
under the case lock, and commits one immutable receipt plus an audit event.
See [boundaries and verification](docs/architecture/LABORATORY_MANAGER_SETUP_REDEMPTION.md).
No account, role, activation, subscription, live delivery or production grant.

## 2026-12-08 — New-manager credentials and authenticator (loopback only)

Parent `192dbd7e053c3c0d9c5a118dcbd977acdaac8291`. The normal setup
page advances to a password and authenticator form. The encrypted
continuation is bound to the rotated guest session. Valid password policy
and a live TOTP create one private, audited draft; the approved evidence,
login generation and ticket expiry are rechecked in PostgreSQL. See the
[contract and remaining release gates](docs/architecture/LABORATORY_MANAGER_ENROLLMENT.md).
This is not an account and does not activate a laboratory or start an entitlement.

## 2026-12-08 — New-manager activation and subscription start (synthetic only)

Parent `e3276e91bbe5de8b55624599bb07ea9f53b3e306`. A separate default-off
activation form accepts a fresh authenticator code from the same guest session.
PostgreSQL locks current approval and commits one synthetic user, laboratory,
membership, scoped role, subscription-start receipt and audit together.
[Activation design, verification and release gates](docs/architecture/LABORATORY_NEW_MANAGER_ACTIVATION.md).
This does not enable real registration, billing, existing-manager activation or deployment.

## 2026-12-08 — Second laboratory activation (synthetic only)

Parent `781def0380f84de60d993c58f62f8f3166d88386`. The authenticated
organization route checks an existing manager's bound setup ticket and fresh
TOTP, then confirms first-lab authority read-only. The new tenant's lab,
role and approved effective start commit once, without changing the first
lab or its subscription. See [contract and test scope](docs/architecture/LABORATORY_EXISTING_MANAGER_ACTIVATION.md).
The synthetic release draft does not enable web grants, real email or production.

## 2026-12-08 — Populated pilot backup restore rehearsal

Baseline draft #65 `65401e872a5b6d4bb9dfdfe9f1285b6d2c71098f`. Run
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade --restore`.
The fixture backs up both synthetic activation paths and restores into a fresh
PostgreSQL cluster. Durable table contents, subscription starts, immutable
audit, runtime grants, and a fresh MFA login are tested. No archived sessions,
cache or reset broker rows are restored. This is a logical fixture restore;
it does not certify production backup, failover, or a release.

## 2026-12-08 — Chromium pilot journey

Baseline draft #65 `b524f3dc06ee1c966a1582406947050b3ead2612`. The
optional `--browser` rehearsal drives the real Laravel confirmation,
evidence, approval, and both manager activation journeys from Chromium in
a disposable database. See [the browser test boundary and command](docs/architecture/LABORATORY_PILOT_BROWSER.md).
A synthetic, in-memory envelope supplies the link. No Postmark delivery,
production grants, practitioner identities or deployment.

## 2026-12-08 — Opt-in Postmark Sandbox rehearsal

Baseline draft #65 `bde601337f05a767fa039f9b794edde91a5d9649`. The Chromium
fixture can optionally send its synthetic link once to the Postmark blackhole
after validating the exact Sandbox server. Provider details must match before
the local browser flow continues. See [scope and instructions](docs/architecture/LABORATORY_POSTMARK_SANDBOX.md).
Offline checks do not establish provider delivery. No live worker or grant.

## 2026-12-08 — Repeatable hosted pilot verification

Baseline draft #65 `96677cb463badf1b9e37cb033c7425ef51faf722`. Adds a
read-only GitHub Actions workflow for offline mail safeguards, both populated
upgrade cases, a fresh-cluster logical restore and the Chromium pilot journey.
It complements Application foundation rather than duplicating its full PHPUnit
run. Hosted result must be checked on the exact revision; do not infer
Postmark provider delivery, independent review, deployment or enablement.
Rollback: revert only this CI/documentation increment.

## 2026-12-08 — Populated pilot stop-switch rehearsal

Baseline draft #65 `05a6e8a60eda2e21bd22f35d692985d454bf3e41`. The
Chromium pilot checks a second local app process with all pilot flags off
against the same populated PostgreSQL fixture. Pilot routes close;
ordinary dashboard and laboratory access stay reachable, and neither
subscription receipt changes. See [browser scope](docs/architecture/LABORATORY_PILOT_BROWSER.md).
This checks the configuration stop switch, not production worker drain,
ACL revocation, rollback timings, or provider delivery. Revert these
test/documentation changes together if the rehearsal itself regresses.

## 2026-12-16 · BR-005 web intake and manager entry
Source baseline b57c23f3 includes #80 and #65. Review [the web intake scope](docs/architecture/LABORATORY_WEB_HANDOFF.md).
This follow-up submits synthetic lab requests before confirmation and takes the manager through fresh login to an authorized lab. It does not open production registration or operate a mail provider.

## 2026-12-17 · Super Admin dashboard

Continue from ea2be980 on feat/platform-dashboard. Only the isolated launcher and verification suite opt in. Check the actual branch, CI, protected approvals and open deployment gates. No real prices, billing, geography or clinical data.
[Scope, evidence and rollback](docs/architecture/PLATFORM_DASHBOARD.md).

## 2026-12-18 · Laboratory team

Merged #82 at 588bbcf90f3476ab56f37da49ed3db03e1c9d34e after owner review and 12 successful checks. The 13 main push jobs also passed. Continue on feat/laboratory-team-dashboard and consult the [pilot contract](docs/architecture/LABORATORY_TEAM.md). This reconciles the local staff work with current main. Do not layer the older conflicting #75–77 snapshots over it. Verify latest CI, role/session cases and owner approval before merge. Delegated administrator powers, entitlement policy, patient workflows, live mail and production remain gated.

## 2026-12-18 · Subscription and deputy continuation after #83

Branch feat/laboratory-subscriptions, based on 4e88c1716abb81e6994cea3bb8963d38503ea00e. See [scope and evidence plan](docs/architecture/LABORATORY_RENEWALS.md). Check the exact branch head and protected review before integrating. Require the PostgreSQL foundation suite and full --upgrade --restore --browser rehearsal including the independent localhost --verify run. Keep the calendar and deputy decisions isolated pending policy review. Do not enable production, infer patient authority, charge, revoke ongoing care or revive paused members. No price, limits, rank changes or clinical functionality are part of this change.

### #84 verification follow-up

The complete pilot and application passed at 81c998f7. Follow-up coverage explicitly restores a populated renewal and checks paused staff and suspended administrator safeguards. Fresh logins are keyed to password authentication time. Verify the newer head independently of 81c998f7. No production approval implied.

## 2026-12-19 · Administrative audit pilot

The approved #84 merged to bc3b3d7 with all 16 main jobs passing. ADR 0004 step 7 adds the [restricted administrative audit pilot](docs/architecture/ADMINISTRATIVE_AUDIT_PILOT.md) to the existing platform dashboard. The deployment grants remain unchanged. See AdministrativeAudit.php, dashboard-audit.js, the staged reader-grant migration, disposable administrative-audit-v1.sql and check-audit.sql, local-dev/audit-smoke.cjs and laboratory-pilot.cjs. Keep the pilot local and synthetic. Check the exact candidate's protected workflows, 22 durable table fingerprints, browser-copy revocation and CODEOWNER approval before integrating. No production, external provider or clinical enablement. Retain the #84 fallback.

### 2026-12-19 · Audit verification follow-up

Candidate 51a240d passed 165 foundation tests, isolated recovery, audit SQL and HTTP, and the audit layout checks. The final throttle probe stopped at an ambiguous CSRF locator shared by two account forms. The UI and test now identify the exact sign-out form. The fixture also asserts grant lock contention using two real database connections. Recheck the complete candidate and the actor throttle on the new revision.

### 2026-12-19 · Local gateway and audit limit

Revision 76404f8 passed the two-connection grant lock check. The direct Playwright POST in the final throttle probe lacked the loopback Origin required by the gateway. The test now asserts rejection without Origin before sending same-origin requests and requiring both successful reads and throttling. No application or gateway changes. Recheck the latest run.

## 2026-12-20 · Geography continuation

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
