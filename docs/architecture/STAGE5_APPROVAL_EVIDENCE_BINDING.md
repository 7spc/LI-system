# Stage 5 — exact review evidence binding for approval

**Unwired, synthetic verification only.** Parent
`fee9f5d8868b6427513f462a2fe5608870cef1f3`. Builds on the private
[registration evidence](STAGE4_REVIEW_EVIDENCE_STORAGE.md) and the
[approval ledger](STAGE5_APPROVAL_LEDGER.md). No HTTP, IAM, billing, mail,
feature flag or runtime grant changes.

## Storage and concurrency

- A new approval must supply the latest evidence revision for its own
  application. That revision must be submitted and structurally complete:
  separate licence and applicant-authority checks and a clear duplicate
  disposition. A composite key precludes linking a different case. Missing,
  withdrawn, held, incomplete or stale evidence cannot create an approval.
- Evidence and approvals take the same per-case lock. The trigger reads both
  histories after obtaining the lock and requires PostgreSQL READ COMMITTED
  so an earlier transaction-wide snapshot cannot authorize an append after
  a wait. Independent cases do not serialize. This does not implement
  cross-case matching for the same facility.
- Both sides' newest rows determine the private diagnostic projection.
  A later amendment or withdrawal removes the old decision from this
  projection. Even a new complete review does not revive the old approval.
  An invalidation may still be appended when evidence is stale or missing;
  it preserves the exact prior evidence reference for audit. No approval
  history is rewritten. The view is not an authorization surface.
- The additive migration preserves predecessor rows with an unset
  evidence revision. It does not fabricate historical evidence and those
  rows never qualify in the new projection. No backfill or data import.
  Rollback of client code means keeping the candidate unwired; retain
  evidence and audit. The migration is forward-only.

## Remaining integration

References here attest only that the fields are structurally present. The
trusted producer must check event ownership, validity and application
binding. The future reviewer adapter must independently verify current
platform authority, recent approved MFA and the expected case revision in
the same primary transaction. Do not grant the web role ownership, write
access or a generic view of all cases. Any future activation adapter must
acquire the same case lock before reading the exact current versions and
independently check identity and required setup. Nothing in this branch
creates membership, a subscription start or setup links. Duplicate hold
resolution, separate security review and production release gates remain
open.

## Verification

The isolated Laravel runner
`python3 tests/verification/stage5-setup/laravel-rehearse.py --foundation --upgrade`
checks both legacy database and populated pre-binding ledger upgrades, using
loopback PostgreSQL 17.12 and PHP 8.4.27. It checks wrong case/revision,
incomplete/held/withdrawn evidence, invalidation audit, approval/evidence
contention, stale-snapshot rejection and no runtime release.
Both populated upgrade checks passed. Foundation: 155 tests / 1,250
assertions; registration and binding: 5 tests / 101 assertions; ledger:
3 tests / 67 assertions; prior session fixture: 1 test / 88 assertions.
PHP syntax, Pint, PHPStan (app scope), Composer validate and locked audit
also passed.
No Chromium, hosted CI, independent review or production activity was run.
