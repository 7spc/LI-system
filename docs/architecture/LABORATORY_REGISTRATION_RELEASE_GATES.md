# Laboratory registration — release gates and verification order

Baseline main `2c1bf72af71187626e3cbdbc56a61845e7d8caf6`.
The owner wants implementation through release readiness, with final
verification after assembling the candidate. This does not authorize live
deployment. Storage PR #63 is merged and its main checks passed. No public
registration or production dashboard decision is present.

## First increment: consume an initial email proof

The new private migration and the unwired Laravel service consume a
challenge and create exactly one pending evidence snapshot on the same
primary transaction. The caller supplies a case and challenge reference
plus a random proof; only its SHA-256 digest reaches the database. The
case lock, scoped challenge, server expiry and single initial snapshot deny
wrong-case requests, repeated proofs and expired requests. Success clears
the digest, retains the opaque event reference, and does not create approval,
membership or a subscription. The DB operation is invoker-rights, with
no grant to PUBLIC or the application role; no mail or HTTP route exists.

The challenge is populated by the owner in tests. This is **not** a
complete verified-delivery system: production must bind issuance to the
actual intended recipient, use a reviewed isolated worker and durable
delivery, define replacement/expiry and abuse limits, and not expose raw
proofs in logs. Do not pass owner credentials to a web process. Add a
separately reviewed lifecycle for withdrawal/email changes, address
binding and used/expired challenge retention before exposing this flow.

## Second increment: private issuance and in-process mail rehearsal

`InitialEmailIssuance` reserves a case-bound synthetic recipient and one
valid geography tuple, then issues a digest and a sealed delivery in the
same primary transaction. It does not accept an address when issuing or
retrying; only a previously reserved `@example.test` address is eligible.
Case-scoped authenticated encryption binds the contact to the case and the
delivery envelope to the exact challenge. The case lock serializes
reservation, issue, and redemption. Pilot-only lifetimes are 20 minutes
and at most three credentials per case, with replacement only after expiry.
These are not public anti-abuse limits or permanent retention rules.

`SyntheticInitialEmailDelivery` uses only Laravel's in-process array
transport. It atomically claims the current envelope, checks its purpose,
case, challenge, recipient type and token digest, then captures one message
and clears its sealed payload. An invalid envelope or uncertain result is
held rather than retried; successful confirmation also clears the envelope.
The synthetic link uses a fragment and goes to an intentionally non-resolving
host. This increment proves issuance through confirmation in a PHP/PostgreSQL
test, not a browser flow or provider delivery. It adds no new grants, command,
route, default configuration, or external transport.

Before real use, add reviewed operator/runtime roles, authenticated public
intake and a POST confirmation page, global/address/IP/attempt throttles,
retention and withdrawal handling, and a separately approved delivery worker
with claims, reconciliation, and provider Sandbox verification. Never grant
application sessions the migration-owner credentials. A restore must include
the app's key handling and a clean way to invalidate unredeemed links; the
additive private migration is forward-only.

## Build dependency order

| Slice | Acceptance gate |
| --- | --- |
| Trusted intake and issuance | Scoped synthetic pilot, server-validated locality, verified recipient binding, single-use POST proof, bounded resend and attempts, privacy-safe audit and provider Sandbox only. |
| Evidence and reviewer write | Verify licence and authority separately through reviewed sources, preserve matching issuer/licence hold across concurrent applications, authorize live reviewer and recent approved second factor, bind same primary transaction and exact request revision. |
| Dashboard and setup | Staff cannot see or act on the platform queue; reviewers can only exercise authorized actions; new-manager setup remains separate; existing manager retains first-lab access; approval alone never starts terms. |
| Atomic activation | Revalidate current case, trusted evidence, plan, identity and setup; one audited membership and term start; duplicate retries, stale or revoked sessions and failure leave no partial state. |
| Rollout preparation | Agree on deployment destination and configuration using synthetic data first. Prepare database backup/restore, release/rollback, monitoring and worker-drain runbook. No staging host is assumed. Full-loss Super Admin recovery is deferred, not silently waived. |

## Final verification, after assembling the release candidate

Freeze the exact head and run clean installation plus populated migration
and restore; PHP lint/static/dependency checks; local PostgreSQL and
authorization/replay/race regressions; full browser journeys including
mobile and platform MFA; coordinated worker/restore rehearsal; and approved
exact-head protected CI and independent review. Test email only in Sandbox
with no real inboxes. Report limitations separately; local storage passes
do not establish production readiness. Do not activate or deploy by default.

## This increment's evidence

`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade`:
PASS in disposable PostgreSQL 17.12 and PHP 8.4.27 (155 foundation tests,
10 targeted storage/proof tests, and two synthetic populated upgrades).
Wrong case/challenge, expiration, duplicate redemption and lack of runtime
privileges tested, and outer rollback verified. PHP lint/Pint/PHPStan,
Composer validation/audit, and strict repository contract passed.
Browser, provider, hosted CI and production tests were not run here.

## Second increment's evidence

`python3 tests/verification/laboratory-approval/rehearse.py --upgrade --foundation`:
PASS with PHP 8.4.28 / PostgreSQL 17.12, 155 foundation tests (1,250
assertions), 15 targeted tests (299 assertions), and two synthetic
predecessor upgrades. Covered encrypted recipient binding, retry limits,
role denial, rollback, non-duplication after a failed delivery acknowledgement,
and consumption of the exact message's link. PHPStan, Pint on changed
files, Composer validation/audit and strict quality contract passed.
Browser checks, Postmark/provider verification and protected CI were
not run for this increment. This is not the final release candidate.

## Third increment: the same case crosses a real HTTP/session boundary

The disposable harness in `tests/verification/registration-http/` starts
Laravel on loopback and actual PostgreSQL with a separate migration owner
and restricted runtime login. A **fixture-only SQL script** grants that
login only function execution for confirmation; its non-login function
owner has bounded privileges. The browser application gets no owner
credentials, no table read access to contact/challenge data and no direct
insert access to review evidence. Neither the grants nor the rehearsal
route are installed by ordinary configure/migrate/deploy commands.

`python3 tests/verification/registration-http/rehearse.py` passed on
PostgreSQL 17.12 and PHP 8.4.28. The captured synthetic message provides
the proof over the private harness pipe, not an HTTP mailbox. GET is
read-only. A POST with missing CSRF is refused; an incorrect proof is
refused; the correct POST creates exactly one incomplete pending review
revision; replay is refused. There is no approval or tenant activation,
and no proof in the server access log. PHP/JS/Python syntax and the
quality contract passed.

The Arabic page clears the link fragment from the URL before submitting
via a same-origin, CSRF-protected POST. The real-browser assertions live
in `backend/tests/browser/registration-confirm.cjs` (add `--chromium`
to the runner; install its locked browser tools first). **BLOCKED locally:**
the Playwright binary download returned HTTP 403; the Debian Chromium
fallback could not start because socket creation was denied. Run the
browser check in an approved final test environment; this HTTP evidence
is not a Chromium pass. The test-only integration is not a public route,
production role design, staging deployment, or release approval.

## Fourth increment: a reviewed decision against the confirmed case

The isolated registration HTTP rehearsal now serves an Arabic per-case
review form behind the actual Laravel platform login, session epoch and MFA
middleware. The write requires an unused authenticator code for this
action, not just a logged-in session or an earlier recovery code. The
same primary transaction locks/revalidates the current identity, mode,
platform grant and case, then validates the submitted evidence revision.
It appends evidence and an audited plan decision atomically. The scoped
fixture runtime has no direct read access to the source or insert access
to the ledger. The exact Laravel user ID authorizes the request; its
canonical uppercase ULID is stored in the ledger.

The authority and licence references come from different, owner-seeded
synthetic records, not client-provided flags or email. A matching issuer
and licence number in the frozen fixture puts the request on manual hold
without a decision. A clear review can record tier and term as
`approved_pending_setup`; it never creates the laboratory or starts
membership, billing or a subscription. The review view exposes no
applicant contact or proof. An audit failure rolls back both evidence and
approval; stale revision, absent confirmation, ordinary user, missing MFA,
revoked grant and repeated authenticator use are refused.

Local `python3 tests/verification/registration-http/rehearse.py` passed,
using PHP 8.4.28 and disposable PostgreSQL 17.12. This is a review
rehearsal, not a public dashboard or final browser/CI pass. The separate
fixture routes, roles and evidence registry are not installed by normal
migrations. Live trusted evidence sources, concurrency-safe matching for
writeable intake, fuller decision workflows (including rejection),
review of the capability boundary, and trusted setup/activation based on
the current decision are still open. Do not promote the fixture grants
or treat the read form as activation.

## Fifth increment: approved second laboratory and existing manager

The disposable registration rehearsal now carries the same case through
confirmation, fresh-authenticator review, a separately prepared setup,
and activation. The fixture owner can prepare only a currently approved
case that names an existing manager and their first laboratory. It creates
a synthetic pending laboratory, never an approval shortcut. The setup
credential is distinct from email confirmation, expires, is bound to the
exact reviewed decision and manager, and reaches the test runner only by
a private pipe. There is no email dispatch and no ordinary invitation.

The controller requires the existing organization login and a new
authenticator step. It checks current approval and evidence under the case
lock, confirms the manager retains their first lab's administrator role
inside the first lab scope, then writes only in the approved target scope.
Successful activation records a real IAM membership and role on the
disposable schema, the synthetic plan start, consumed setup proof and audit
in one transaction. An audit failure rolls everything back. First lab
access, pre-existing role and simulated subscription, password and MFA
enrollment remain unchanged. Invalidation after setup issuance, a wrong
manager and retries all leave the outcome safe.

`python3 tests/verification/registration-http/rehearse.py` passed with a
real Laravel HTTP stack and disposable PostgreSQL 17.12 / PHP 8.4.28.
The cases are synthetic; no new account, real subscription or external
delivery was enabled. The scope-switching coordinator, setup provisioner,
subscription receipt and query privileges are disposable test code, not a
production security design. Next: connect the new-manager path to a
recipient-bound setup credential, ordinary Laravel password enrollment
and authenticator confirmation, then build the reviewed production
boundaries for both paths before the final release batch.

## Sixth increment: new manager and populated restore

The same disposable Laravel/PostgreSQL workflow now covers both manager
paths. For a new manager, the fixture provisioner resolves the original
confirmed address internally and issues a separate expiring setup proof
bound to that address and the current approval. The setup POST consumes
it once and creates only an ordinary account with a password; a separate
activation proof is bound to that exact new user. No role or subscription
is created at enrollment, and the original enrollment proof does not
work for activation. The actual Laravel sign-in, authenticator
enrollment and MFA middleware are used. A later explicit activation
requires a fresh authenticator step and the exact eligible approval,
then commits membership, term start, proof consumption and audit together.

`python3 tests/verification/registration-http/rehearse.py --restore` passed
with PHP 8.4.28 / PostgreSQL 17.12. It exercised both manager flows, CSRF,
recipient and reviewer boundaries, audit rollback, stale approval,
first-lab preservation and no activation before MFA. It then restored
the populated synthetic database logically to a separate database:
approval/evidence, membership and term receipts, consumed setup proofs
and missing-tenant-context denial were preserved. This is not
production restore, disaster recovery, or evidence of recovery time
for a live deployment. Composer validation/audit, PHPStan, changed
PHP formatting, Python syntax and the strict quality contract passed.

These are disposable test routes, records and grants, not a shippable
runtime. Prepare reviewed production capability boundaries, real
authorized intake/review sources, the protected dashboard and safe
configuration before calling it a release candidate. Keep national
geography expansion, provider Sandbox, Chromium, production-like worker
and recoverability drills, and exact-head CI/review as separate gates.
No real mail, organization, payment or subscription was created.

A separate local regression run,
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade`,
passed 155 foundation and 15 targeted tests (1,549 assertions total) and
both populated predecessor upgrades. These plus the assembled HTTP
rehearsal do not replace final exact-head checks for the staged runtime.
