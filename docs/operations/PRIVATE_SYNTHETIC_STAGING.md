# Private synthetic staging — operator handoff

**Not a deployment authorization.** No Laravel staging host or release
window is approved. This is for a private, temporary non-clinical
rehearsal with disposable synthetic data only. The marketing site, app
production, public registration, Postmark and real email are out of scope.

## Separate the two rehearsals

| Rehearsal | What is allowed | What is not verified |
| --- | --- | --- |
| Private host smoke | Ordinary identity, synthetic sign-in/MFA, authorized tenant reads, health, TLS, backup/restore and rollback. Pilot routes and mail workers stay off. | Registration/activation on a remote host, real issuer data and email delivery |
| Disposable loopback pilot | Run the established Chromium pilot harness with its own temporary PostgreSQL, synthetic actors and array mail. | Public or remote pilot availability and operational recovery targets |

Current pilot controllers intentionally require local/testing with array
mail and loopback checks. Do not use local/test mode on a shared host, add
forwarding exceptions, or grant pilot writers to make the remote smoke
pass. Do not use the fixture owner or fixture seed paths on a host.

## Before provisioning anything

- Record approval for the exact revision, named account/destination,
  who may access staging, spend cap, expiry and cleanup owner. Bind the
  staging hostname to HTTPS behind access control; confirm an unauthenticated
  connection cannot reach the app. Keep it separate from the marketing site.
- Use a separate PostgreSQL database with verified server hostname/CA and
  `DB_SSLMODE=verify-full`; from the actual runtime, verify the connection
  uses TLS and rejects failed CA/hostname verification. Prefer a private
  database network. Keep migration/schema-owner, runtime and backup roles
  distinct. Runtime must not be an owner, superuser or BYPASSRLS member.
- Install locked PHP dependencies; serve only `backend/public`. Use unique
  staging secrets via a secret store, `APP_DEBUG=false`, secure cookies,
  and database session/cache. Explicitly choose the app's array mailer for
  the no-mail rehearsal, do not inject provider secrets, and do not start
  invitation/recovery delivery workers. Leave all lab pilot flags off and
  keep the approved login-realm state fixed for the whole rehearsal.
- Record the pre-change snapshot and test recovery into a second isolated
  staging database with test credentials. Never restore into production.
  Start the smoke only when the snapshot, known compatible prior app
  version, access boundary and rollback owner are confirmed.

## Run and record

1. Verify `/up`, normal account page and restricted access from the chosen
   host. Exercise synthetic sign-in, MFA and ordinary organization reads.
   Confirm the test account sees only its own laboratory and the pilot
   routes remain off. Never record credentials, patient data or token URLs.
2. Record the exact revision and target, UTC start/end, role isolation and
   TLS evidence, backup/restore outcome, smoke outcome, rollback outcome and
   outstanding blockers. An unanswered row is **NOT RUN**, not a pass.
3. Rehearse the stop plan on synthetic data: stop new traffic, keep delivery
   workers stopped and verify no jobs are active; switch to the prior
   compatible app revision and check access and audit continuity. Do not
   apply destructive down migrations. Exercise restore only into the
   separate database; compare expected rows and measure recovery time on
   that host. Remove disposable fixtures/resources at the approved expiry.

## Evidence as of 2026-12-09

- Main `be3bd513dd6a979c18e4a1b5c260f7f66e4c492f` and draft #65
  `467e016c6f04850e8bd2d96fcc657ac98ccb982f` combined cleanly in a local
  Git merge preview. The result has the exact same backend, database
  scripts and laboratory verification directory as the tested #65 head.
  This is a local preview, not a merge or new execution of hosted tests.
- Existing [#65 Chromium and restore run](https://github.com/7spc/LI-system/actions/runs/48032177108)
  exercised the loopback pilot. Host/TLS, route smoke and backup/restore
  on a selected destination are **NOT RUN**.
- [Postmark preflight](https://github.com/7spc/LI-system/actions/runs/48264482984)
  stopped at authentication; no mail sent. Postmark stays paused. No test
  rerun, credential addition, live delivery or public registration.
- Real intake also requires an authoritative issuer registry, verified
  licence-number formats and localities, reviewed matching-key lifecycle,
  final checks, and separate deployment and rollout approvals.

See [foundation setup](../../backend/docs/FOUNDATION.md) and the
[backup runbook](POSTGRESQL_BACKUP_RUNBOOK.md) for existing role and restore
boundaries. Do not treat synthetic evidence as production recovery evidence.
