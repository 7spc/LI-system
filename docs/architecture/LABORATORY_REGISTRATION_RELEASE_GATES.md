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
