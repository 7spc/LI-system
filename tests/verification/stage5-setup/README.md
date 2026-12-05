# Stage 5 manager setup and enrollment rehearsal (BR-005/006/015)

Hussein approved the [#62 design](../../../docs/architecture/STAGE5_TRUSTED_ACTIVATION_REVIEW.md)
for local experimentation only on 2026-12-05. The baseline is
`88c2f83a07b924c5364a2f55b4354d7e5e570640`. This slice implements the
first-laboratory proof **exchange and enrollment** in a disposable fixture, not a Laravel
route, normal account, or actual activation. It deliberately does not use
the legacy invitation workflow.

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
- Evidence on PHP 8.4.28/PostgreSQL 17.12: 35 named local checks passed.
  The optional 36th passed in Chromium 156.0.8078.114 at 375 px, covering
  the explicit link click, password, generated authenticator code,
  and denial of normal access. PHP/JS syntax passed.

## Boundary, rollback and next step

The loopback HTTP server uses separate synthetic data. It has no IAM
accounts, tenant grants, billing clock, contact addresses or runtime
schema and never sends email. A test-only password rule, clock skew and
five-attempt budget are not production defaults. This only demonstrates
provisional password and factor verification; no code was changed in
Laravel and the ordinary login/enrollment service was not used.

The test PHP runtime is the trusted verifier; the SQL role can call its
narrow confirmation routine. A production role split, key custody,
audit, clock/rate handling, reviewed reissue/recovery when browser memory
is lost, and expiry cleanup of encrypted provisional material require
separate review. No real email, existing-manager linkage or atomic
membership/entitlement start was attempted. Next verify the activation
transaction consumes verified setup rather than accepting a client flag;
the existing-manager path must retain existing credentials and grants.

No hosted workflow, deployment, or runtime migration was run. Revert this
fixture-only increment and documentation to return to link-exchange-only
verification; no runtime schema or setting is changed.
