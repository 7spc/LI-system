Warning: truncated output (original token count: 9541)
Total output lines: 301

# LI-System — agent handoff and continuation index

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

## 2026-12-09 — Temporary private Codespaces preview

[Runbook](docs/operations/CODESPACES_SYNTHETIC_PREVIEW.md) and a disposable
Codespaces configuration for a synthetic local database. No host deployment or
mail. Require free account quota and private port verification before sharing.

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

- 2026-11-…4541 tokens truncated… 3 verification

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

## 2026-12-09 — Authenticated Codespaces verification branch

`verification/codespaces-authenticated-preview` extends the disposable
Codespaces branch with one random synthetic platform identity and a real
password/authenticator/dashboard/logout rehearsal. The application still
runs as the restricted local PostgreSQL role. No real data, external mail,
production feature flags, or cloud credentials are used. No main merge.

The isolated check does not verify the hosted GitHub private port. Before
sharing a link, verify owner-only forwarding for port 8080, verify anonymous
access is denied on every checked path, and open the real dashboard behind
MFA. Stop the test Codespace in GitHub when finished; a local server timeout
alone does not stop the Codespace. See the operation runbook.
