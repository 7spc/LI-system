# Stage 5 manager setup and atomic activation rehearsal (BR-005/006/015)

Hussein approved the [#62 design](../../../docs/architecture/STAGE5_TRUSTED_ACTIVATION_REVIEW.md)
for local experimentation only on 2026-12-05. Based on
`c9dd2210bcde98d8d65750662a6fa9a398913c5c`, the fixture covers explicit
activation for a new manager and linking a second lab to an existing identity.
It operates only on synthetic projections, not real Laravel IAM, a live
account, billing, or the legacy invitation workflow.

## Run locally

Prerequisites: Python 3, PHP CLI with Argon2id, sodium and PDO PostgreSQL, and PostgreSQL
`initdb`, `postgres`, `pg_ctl`, and `psql` on PATH. Run as a non-root user.
Everything is synthetic. The runner ignores ambient PostgreSQL connection
variables, starts its own PostgreSQL and PHP processes bound to loopback,
and cleans up its temporary cluster afterward. There is no SMTP/HTTP email
provider. Browser mode uses the existing locked Playwright dependency.

```sh
php -l tests/verification/stage5-setup/proof.php
php -l tests/verification/stage5-setup/router.php
php -l tests/verification/stage5-setup/enrollment.php
php -l tests/verification/stage5-setup/activation.php
php -l tests/verification/stage5-setup/existing-manager.php
node --check tests/verification/stage5-setup/setup.js
node --check tests/verification/stage5-setup/browser.cjs
python3 tests/verification/stage5-setup/rehearse.py
npm ci --prefix backend/tests/browser
python3 tests/verification/stage5-setup/rehearse.py --chromium /path/to/chromium
```

## Design and tests

- A separate issuer generates the 256-bit proof; only the fixture runner
  receives the raw value on its private pipe. The fixture uses a URL
  fragment, not a query string, and clears it from current history before
  an explicit click. No server write on GET. The POST rejects extra fields,
  different origins, and cookies; its response cannot start a normal session.
- A fresh process key protects purpose-separated proof and context digests;
  only digests are written. Ten- and five-minute durations are **fixture
  parameters**, not recommended production defaults. The exchange database
  role cannot read proofs or issue. The issuer cannot exchange.
- PostgreSQL locks the approved case before checking approval, monotonic
  revision, recipient, plan revision, identity classification, hold, and
  expiry. The compare-and-consume and context insert commit together. Fault
  injection verifies rollback; two observed PostgreSQL lock waiters verify
  actual overlap (one exchange only). A restart must not restore the proof.
- The restricted context alone can begin provisional enrollment. The server
  uses Argon2id and a purpose-derived XChaCha20-Poly1305 key; the context
  digest authenticates the encrypted authenticator seed. Seeds are returned
  once to the local enrollment page and cleared on completion. There are
  no login sessions, cookies, or credential persistence in browser storage.
- Only the server checks the [RFC 6238](https://www.rfc-editor.org/rfc/rfc6238.html)
  code. The fixture checks the SHA-1 reference example, and HTTP and
  Chromium generate codes independently. A PostgreSQL transaction locks
  the approval and reserves an attempt before verification. Five incorrect
  guesses exhaust this fixture's context; a successful code cannot be used
  again. Hold, expiry and revision changes deny confirmation.
- Activation takes only the restricted context. In PostgreSQL it locks and
  rechecks the case, verified enrollment, approval revision, and an
  authoritative fixture plan. The synthetic membership grant, entitlement
  start and audit event share one server-generated time and one transaction.
  Neither MFA alone nor a GET starts a term. Test-plan rows contain no real
  prices, quotas, payment data or expiry policy.
- Evidence on PHP 8.4.28 and PostgreSQL 17.12: 64 HTTP/database checks plus
  one Chromium 156.0.8078.114 check at 375 px. Two observed waiting requests
  produced one start with the same response. Audit failure rolled back both
  writes. PostgreSQL restart preserved the start. The mobile browser dropped
  the first successful response after commit and recovered it on explicit
  retry without issuing another entitlement. PHP/JS syntax also passed.

## Existing manager's second lab

A test-runner-issued session represents a previously authenticated ordinary
identity. The HTTP endpoint uses that fixture bearer only and does not create
or modify accounts. PostgreSQL binds the approved case to the stable identity
ID (not an email), locks case, identity and session in that order, and checks
current identity version, platform history, status, expiry and revocation.
PHP checks a fresh code from the existing encrypted factor. The database
commits its replay marker, synthetic second membership, plan start and audit
together using the same private writer as the new-manager flow. Repeating
from the same still-authorized session can return the existing receipt,
without issuing more access; a different session or another case cannot
reuse the code. The harness compares the original identity (including
password and factor material), first-lab membership, entitlement and audit
before and after. It also checks wrong identities, revoked/suspended
accounts, concurrent retry, audit rollback and restart.

## Boundary, rollback and next step

These tables model one subscription per **synthetic application**, not
a uniqueness constraint over real facilities or existing IAM identities.
No password/factor transfer, normal account, tenant access, real email, or
actual billing occurs. Source did not change in Laravel, and the test
PHP runtime is still the trusted verifier. The fixture does not test a Laravel
session or tenant permission check. Its seeded bearer is a substitute for the
real session middleware, not a proposed production credential protocol or a
login bypass. The fixture runtime is trusted to verify factors. Production
would have to integrate with the authoritative identity-wide TOTP replay
protection and step-up policy, plus real tenant authorization, logging,
key custody and retention. The current cap is per approved case; it is not
the needed identity-wide production throttle. A reviewer should verify
those gates before runtime code or schema changes. Revert this increment
to restore the new-manager-only activation rehearsal. No application schema migration,
hosted workflow, merge, or deployment was run.


## Laravel session adapter rehearsal

From the repository root after `composer install` in `backend`:

```sh
python3 tests/verification/stage5-setup/laravel-rehearse.py
python3 tests/verification/stage5-setup/laravel-rehearse.py --foundation
```

The harness starts a dedicated cluster with an owner and an unprivileged
`li_app`, brings up the real Laravel schema, and registers the verification
route **only from the explicitly invoked PHPUnit test**. The test uses the
real login and MFA endpoints, an encrypted database-session cookie, actual
CSRF middleware, and the organization realm. The request does not carry
an actor, either lab's ID, the selected plan, the clock, or any MFA flag.
The approved case determines the identity and first lab. The handler
rechecks identity and the case under locks, and runs the existing RLS-scoped
permission gate and the first-lab administrator assignment check. No
standard route, app config, or migration is added by this increment.

Only a fresh TOTP is accepted for the activation action. The real verifier's
identity-wide replay state and audit use the same connection and transaction
as the synthetic second-lab writes. Fault injection verifies that rollback
also restores the TOTP step. A repeat on the same authorized session returns
the same receipt. Missing CSRF, premature MFA, a mismatched applicant,
platform realm, a held case, and sign-out deny activation. The actual
first-lab membership/roles and password/factor are compared before and after.

**Not production integration:** the destination consists of fixture-only
membership and subscription rows. No real second-lab grant is written.
The invoked framework test does not start a browser, and the fixture SQL
trusts its test PHP runtime for the verified-factor result. Before a runtime
candidate, review a production-owned application binding and placement of the
authoritative writer, least-privilege grants, account/session revocation
and lock order across writers, and independent evidence. Do not copy fixture
grants or mount the verification endpoint in the application.


## Audited plan decision handoff on the same database

The session test now requires a separately recorded, audited decision:
an approved status alone cannot open a second-lab offer. The disposable
review-writer role can record one choice for a case/revision but cannot read
the decision table or activate. The Laravel runtime role cannot publish.
The decision binds the manager, first lab, revision and plan; the activation
reads the saved choice and rechecks it in the same transaction as the
second-lab receipt. Audit failure rolls back the decision. Repeating the
same decision returns unchanged, and a different choice conflicts. The
fixture covers Silver/Gold and monthly/yearly canonical choices without
introducing production prices, quotas or billing.

[PR #61](https://github.com/7spc/LI-system/pull/61) at
`5301d6214fce97f6ee199003a1fe420d046bc5aa` is a separate unmerged dashboard
experiment for one synthetic case. Its read view exposes plan/term/state,
not the same-primary manager/first-lab binding. Its write uses a different
database connection from reviewer identity validation. Do not use that
view, its fixture grant, or a copied choice as production activation
authority. This increment rehearses the contract on one PostgreSQL primary;
it does not wire #61 to the live app or claim an approved production store.

PHP 8.4.28/PostgreSQL 17.12: the real Laravel session test passed with 88
assertions, including missing/stale/unaudited decision denial before TOTP,
review-role separation, rollback, conflict, and preservation of the approved
Gold yearly choice. The older standalone rehearsal still passed its 64
non-browser checks. Next review the authoritative registration writer and
immutable approval, duplicate-case and tenant binding before any runtime
migration. Removing this test increment restores the previous local
session rehearsal without changing application state.
