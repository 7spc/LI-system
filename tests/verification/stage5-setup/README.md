# Stage 5 manager setup-link rehearsal (BR-005/006/015)

Hussein approved the [#62 design](../../../docs/architecture/STAGE5_TRUSTED_ACTIVATION_REVIEW.md)
for local experimentation only on 2026-12-05. The baseline is
`88c2f83a07b924c5364a2f55b4354d7e5e570640`. This slice implements the
first-laboratory proof **exchange** in a disposable fixture, not a Laravel
route, normal account, or actual activation. It deliberately does not use
the legacy invitation workflow.

## Run locally

Prerequisites: Python 3, PHP CLI with PDO PostgreSQL, and PostgreSQL
`initdb`, `postgres`, `pg_ctl`, and `psql` on PATH. Run as a non-root user.
Everything is synthetic. The runner ignores ambient PostgreSQL connection
variables, starts its own PostgreSQL and PHP processes bound to loopback,
and cleans up its temporary cluster afterward. There is no SMTP/HTTP email
provider. Browser mode uses the existing locked Playwright dependency.

```sh
php -l tests/verification/stage5-setup/proof.php
php -l tests/verification/stage5-setup/router.php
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
- Evidence on PHP 8.4.28/PostgreSQL 17.12: 19 named local checks passed.
  The optional twentieth passed in Chromium 156.0.8078.114 at 375 px:
  navigation sent no proof URL or POST, the click exchanged once, and no
  browser cookie/storage or normal dashboard access was granted. PHP/JS
  syntax passed. No hosted workflow, deployment, or runtime migration run.

## Boundary, rollback and next step

The fixture stores only approvals, proofs and restricted contexts. It has
no IAM accounts, tenant grants, billing clock, email addresses or runtime
schema. It therefore proves that this slice cannot grant those outcomes,
not that deployed Laravel integration is secure or complete. It does not
consume the context downstream, handle real proof delivery or lost
responses after commit, create provisional passwords, verify MFA, or test
the existing manager's previously approved identity on a second lab.
Rate limits, redacted operational audit, key and token custody, reissue,
normal IAM integration and coordinated rollback require separate design
and tests. Do not expose this server outside the disposable loopback
environment. Revert these fixture files and their documentation to remove
the candidate; no runtime schema or setting is changed.
