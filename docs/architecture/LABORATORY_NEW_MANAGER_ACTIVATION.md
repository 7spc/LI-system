# BR-005 / Stage 5: synthetic new-manager activation

Baseline `e3276e91bbe5de8b55624599bb07ea9f53b3e306`. The application
can activate a **new** manager against the real pilot approval, matching
claim, ticket, setup receipt, and credential draft in a disposable
database; no production capability grants are present. The two feature
flags are off by default. Non-loopback, non-local/testing, non-array mail
and non-synthetic email domains cannot take this path.

- Activation uses a new TOTP step, not the step consumed by enrollment.
  The sealed recipient is read from the currently confirmed approval; a
  browser cannot choose an email, tenant, plan or role. Any existing account
  collision stops activation without changing the existing account.
- One database transaction takes the mode and case locks, verifies the
  current evidence again, enters only the approved tenant scope, creates
  the manager, laboratory and role, and records the approved tier, term
  and effective start with an append-only audit. Database checks verify
  that organization, active manager membership and role really exist.
  Retry, conflicting writes and audit failures cannot create a second start
  or leave partially created records. No charge is initiated.
- No auto-login follows activation. Recovery codes are created with ordinary
  hashed storage and shown once to the authorized session after commit.
  The synthetic display name is not a verified real organization name.
  The enrollment draft is not purged by this change; reviewed purge and
  key/recipient handling must precede any real use.
- Stop with both flags off and revoke the reviewed capability grants. Keep
  audit records and settle any enabled-pilot cases through a reviewed
  recovery/drain procedure. Do not drop append-only rows.

Verification: `python3 tests/verification/laboratory-approval/rehearse.py
--foundation --upgrade` runs in disposable PostgreSQL and exercises ordinary
Laravel routes, limited function ownership, one-tenant isolation, new versus
replayed TOTP, case-lock contention, explicit CSRF, forbidden plan override,
atomic rollback on audit failure, receipt idempotency, and ordinary sign-in
to the intended lab. Final Chromium, timed expiry, populated restore,
Postmark Sandbox and full combined candidate checks are distinct gates.
The existing-manager path still requires fresh authenticated MFA and
first-lab preservation against these actual approval records. Prior to any
rollout also verify the issuer and real lab identity data, official pilot
geography, target environment, and independent protected-branch review.
