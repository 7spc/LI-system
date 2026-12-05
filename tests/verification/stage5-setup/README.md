# Stage 5 manager setup and atomic activation rehearsal (BR-005/006/015)

Hussein approved the [#62 design](../../../docs/architecture/STAGE5_TRUSTED_ACTIVATION_REVIEW.md)
for local experimentation only on 2026-12-05. Based on
`3efdad496567f54e705c1d16332806449e476fc8`, the fixture now connects
first-laboratory proof exchange and enrollment to an explicit activation.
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
- Evidence on PHP 8.4.28 and PostgreSQL 17.12: 52 HTTP/database checks plus
  one Chromium 156.0.8078.114 check at 375 px. Two observed waiting requests
  produced one start with the same response. Audit failure rolled back both
  writes. PostgreSQL restart preserved the start. The mobile browser dropped
  the first successful response after commit and recovered it on explicit
  retry without issuing another entitlement. PHP/JS syntax also passed.

## Boundary, rollback and next step

These tables model one subscription per **synthetic application**, not
a uniqueness constraint over real facilities or existing IAM identities.
No password/factor transfer, normal account, tenant access, real email, or
actual billing occurs. Source did not change in Laravel, and the test
PHP runtime is still the trusted verifier. The fixture does not test the
existing-manager second-lab flow, real tenant-map revocation, or production
key custody, audit, versioning or retention. A reviewer should verify
those gates before runtime code or schema changes. Revert this increment
to restore the enrollment-only rehearsal. No application schema migration,
hosted workflow, merge, or deployment was run.
