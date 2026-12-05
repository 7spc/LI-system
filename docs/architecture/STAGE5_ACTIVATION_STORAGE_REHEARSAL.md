# Stage 5 — synthetic activation storage rehearsal

Tests the owner-approved [subscription effective-date rule](SUBSCRIPTION_RANKING_REQUIREMENTS.md#2026-12-01--initial-subscription-effective-date)
under durable PostgreSQL transactions. It complements the offline
[subscription UI preview](https://github.com/7spc/LI-system/pull/58). This is
verification-only SQL. It does not create end-user accounts, entitlements,
application routes, customer subscriptions, charges, prices or plan quotas.

The synthetic approval references one plan revision and one monthly or yearly
term. Later revisions coexist without changing the prior approval. A separate
fixture represents completed password and MFA setup. Only then can a test
transaction create its first effective timestamp and audit row. The two writes
commit together and a same-case retry reads the original timestamp without
making another record. No network call is in the transaction. The test uses a
case-scoped transaction lock for serialization and primary keys for uniqueness.
The fixture caller is trusted: seeded setup flags and direct fixture permissions
are not reusable identity or authorization interfaces.

## Evidence

Run `bash tests/verification/stage5-activation/rehearse.sh` with PostgreSQL
binaries on PATH, as a non-root user. The harness uses a newly created
loopback database with distinct generated SCRAM credentials and no production
data or credentials; it stops the cluster at exit. Local PostgreSQL 17.12:
**5 checks passed**:

- Approval alone, missing approval and missing MFA never start a term.
- Explicit rollback preserves neither an activation nor its audit.
- Forced audit write failure leaves no partial term or audit.
- Two calls for the same case overlap (the second backend is observed blocked
  by the first). Both return one original start, with one durable audit and
  the original plan revision and yearly term.
- After a server restart, retry returns the same effective timestamp.

No real MFA assertion, billing or payment integration, range/renewal dates,
migration, load test or hosted deployment was verified. A real flow still
needs authorization, approved versioned plan policy, retention, schema and
application review, and a trusted activation boundary. The harness does not
sign off those decisions. Revert the verification files if needed; there is
nothing to revert in an application database.
