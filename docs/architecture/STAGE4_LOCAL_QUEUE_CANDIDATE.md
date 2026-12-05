# Stage 4 local review queue candidate

**Status: local synthetic candidate. Do not merge or deploy from this evidence.**
Base: `63450eb0bd5f2a74ab42d697a131ac2cc69215ac`. Scope: BR-005, BR-013–016,
BR-018–024. [Design review #56](https://github.com/7spc/LI-system/pull/56)
covers the design, not the code in this candidate. [Rehearsal #55](https://github.com/7spc/LI-system/pull/55)
supplies the synthetic schema and initial tests. Only the owner-approved
Diyala → Jalawla → Al-Saadiya chain is in scope.

The actual Laravel dashboard now calls a local-only reader when specifically
enabled. Ordinary deployments keep the existing shell. The additional page
action is an authenticated, CSRF-protected POST: the session-bound encrypted
cursor travels in the request body, not in a link or query string. The feature
has no public signup, proof, decision, account, subscription, payment, mail
or clinical API. No default grants, application migrations or workflow
changes. Test DDL is under `tests/verification`, not Laravel migrations.

## Boundaries and failure behavior

- Default off. The application requires local mode, debug off, array-only mail,
  a direct loopback host and peer, no forwarded headers for peer/host, the
  isolated IAM database/role and separate fixture-reader credentials. This is
  not a substitute for binding and firewall restrictions: never place the
  opt-in candidate behind a proxy or use any production data/keys/credentials.
- The queue uses the same identity, realm, MFA and CSRF middleware as the
  authenticated platform shell. A separate service checks the active
  super-admin assignment and identity under a database transaction each time.
  Normal administrators and members cannot read the projection through it.
- Only the stage-specific read credential talks to the synthetic view. The
  service checks current database and role, checks the approved catalog join
  and sends only the approved projection to the page. Contact fields and
  proof data are not requested. The displayed lab label is synthetic.
- Each successful page read records a redacted event; no applicant identifiers
  or cursors. Failed catalog, connection or write produces an unavailable
  response without queue content. Existing revocation protects subsequent
  requests, not already admitted reads; no cutover guarantee is implied.
- Unset or turn off the flag to restore the existing shell; stop the local
  rehearsal and its disposable cluster. Nothing in an existing database has
  to be dropped or reverted.

## Reproducible evidence

Install the locked PHP dependencies and use PostgreSQL binaries on PATH.
Run `bash tests/verification/stage4-persistence/rehearse.sh --dashboard`
as a non-root user. The harness starts a disposable loopback cluster, seeds
only synthetic records and uses the real Laravel routes, not a test-only
route or view composer. It stops the cluster on exit. No app database or
credential is supplied by the caller.

Local PHP 8.4.28 / PostgreSQL 17.12: **1 PHPUnit HTTP test, 121 assertions
and 4 restart checks passed**. The existing shell remains healthy with the
toggle off or a non-local/forwarded request. Synthetic test cases cover
role/MFA, wrong catalog, page cap and tied boundaries, CSRF, cursor expiry,
cross-reviewer and revoked-reader cases, redaction and audit-down behavior.
SQL-only restart mode, PHP lint, PHPStan and repository quality contract
passed. No browser, load or hosted deployment validation of this candidate.
Release or shared staging requires independent review of this exact code and
its host/DB configuration. No recovery work or production changes.
