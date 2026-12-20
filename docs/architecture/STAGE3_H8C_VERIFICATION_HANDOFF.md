# H8c — executable verification handoff (BLOCKED)
Source/metadata baseline c92f455869e00bca43379159323e624a5a84b568, PR #53; base f59d575241e073b9db31799c679af02ad6665e9a. Snapshot 2026-11-26. This document prepares verification; it is not executed test evidence or a release approval.

## Observed evidence before this increment
- 68 commits ahead, 0 behind; GitHub comparison returned 100 changed files, +6277/-86. These are baseline comparison figures, not the post-H8c head.
- All 11 completed workflow runs returned failure. Selected application (45900115635), client (45900115520) and map (45900115526) runs returned zero artifacts. Five selected job IDs (140183548671, 140183549061, 140183548420, 140183548745, 140183548551) returned zero step summaries. No submitted PR reviews returned.
- No executable assertion result established. Failure cause not independently established; owner-reported budget restriction remains. No manual rerun requested. All executable checks NOT RUN in this increment; independent review NOT VERIFIED.

## Test harness source corrections
Legacy browser seed now requires CLI, testing environment and li_test, matching the existing realm seed guard. Both browser steps use private temporary fixture files and cleanup traps before seeding; legacy server gains bounded readiness check, explicit realm-disabled config and process cleanup. Preserve both browser suites and all assertions. Remove legacy screenshot capture from default CI because it is not uploaded or required for any assertion; the script retains optional capture for separately reviewed synthetic use. Distinct synthetic owner/runtime passwords for this disposable CI service; owner environment variables removed from HTTP server process, restricted DB role and credentials supplied explicitly. No real credentials, production changes or runtime privileges. Existing test harness still shares a disposable database/cache; not a hardened production boundary. These edits and workflow YAML are unexecuted. No budget workaround, runner changes, check removal or manual invocation.

## Verification order (when explicitly permitted)
Use fresh disposable PostgreSQL 16, PHP 8.3 and Node 22 and record the exact commit SHA, environment versions, commands, start/end timestamps, exit codes and sanitized results. Keep secrets, tokens, recovery codes and patient data out of artifacts. Do not use production DB or shared environments, and do not use owner credentials for HTTP. Run existing workflow definitions at the reviewed exact head, in dependency order where applicable; check all required jobs, not just workflow-level conclusions.

| Gate | Existing source/commands and required output | Current state |
|---|---|---|
| Repository structure and quality | Project map integrity, Quality foundation, Laravel bootstrap smoke, Laravel tenant adapter contract and IAM policy prototype workflows; inspect all job steps and diagnostics | NOT RUN |
| Backend build and security | Application foundation: composer validate --strict --no-check-publish; composer install --no-interaction --prefer-dist --no-progress; composer audit --locked; vendor/bin/phpstan analyse --no-progress; existing PHP smoke and syntax checks | NOT RUN |
| Real database | Existing disposable workflow migration as owner, grant_runtime.sql as owner, restricted li_app connection, vendor/bin/phpunit --log-junit foundation-results.xml; verify schema/trigger/ACL/RLS, concurrency, rollback and negative auth results | NOT RUN |
| Database contracts | PostgreSQL live tenant transaction integration, PostgreSQL RLS integration, PostgreSQL tenant transaction unit checks and Database isolation prototype; review real executed assertions | NOT RUN |
| Client contract and builds | npm run check:structure; npm test; npm run test:api-client; npm run test:native-auth; existing workspace builds; separate standards-compliant OpenAPI 3.1 parse and live conformance review (not currently complete) | NOT RUN |
| Browser | Both existing identity and realm scripts in the disposable workflow; verify UI, CSRF, realm/MFA, replay and logout; verify additional platform TOTP, enabled scoped browser and TLS/accessibility cases in reviewed isolated harness | NOT RUN / additional coverage pending |
| Operations and capacity | Physical-recovery job, representative PostgreSQL query/lock measurements, staging TLS/SMTP, queue crash/retry and cutover/restore rehearsal with independent review | BLOCKED |
| Full-factor loss | Sole owner: [offline procedure and disposable rehearsal](STAGE3_SOLE_OWNER_RECOVERY_DRILL.md); controlled mechanism and drill evidence outstanding. Other account scopes require their own authority and evidence policies. | BLOCKED |
| Release | All required checks on exact head, independent security and code review, protected branch status, reviewed rollout/rollback, explicit owner merge approval | BLOCKED |

A failed or missing job is not PASS. Preserve the failure evidence; fix the underlying problem in source and reverify on a new exact head. No automatic bypass, waiver, data deletion, flag activation or merge. Current production recovery fencing, workload isolation, stale scoped intake identity snapshot, inviter lifecycle and source review completeness remain unresolved; passing existing tests alone would not resolve them. Geography PR #52 remains independent.

## Handoff status
H1–H8 source increments staged; H5c implementation and H8c executable verification remain open. Stage 3 is not closed. Do not mark PR #53 ready for review/merge or advance dependent production implementation as if verified. Independent planning/specification work for later stages is possible only without weakening this dependency gate. No tests, migrations, mail, DB changes, scans, performance checks, workflow rerun, deployment or merge performed here. Source revert of harness/doc changes is possible before release; do not remove required tests to resolve a failure.

2026-11-27: Agent continuation index added at ../../AGENT_HANDOFF.md; Stage 4A documentation-only planning at STAGE4_REGISTRATION_DESIGN.md. This is not an upstream gate waiver or Stage 3 closure. All execution remains NOT RUN.

## 2026-12-01 — Sole-owner recovery handoff

Parent `6f980852c335ec736e57681da3a375e1c63cfa4c`. [Incident procedure outline and rehearsal criteria](STAGE3_SOLE_OWNER_RECOVERY_DRILL.md). Owner policy recorded; controlled replacement and drill evidence outstanding. Tests and drill NOT RUN. Documentation only.
