# Stage 4 — private storage for registration review evidence

**Unwired migration candidate; synthetic data only.**
Parent `0bf73aa0052839d05208104bbf91ce9fcd2be7ac`;
see the [same-primary integration review](STAGE5_REVIEWER_WRITE_INTEGRATION.md).
Implements a storage increment for BR-005 and the geography hierarchy part of
ADR 0004. Does not implement registration intake, reviewer authentication,
licence/authority verification, approval or activation.

## Storage contract

- A row refers to one stable application/target binding in the approval
  ledger. The first revision represents an already verified submission,
  with an opaque email-verification event reference and no review facts.
  This does not issue, consume or verify a token; a future trusted producer
  must confirm that the referenced proof belongs to this application.
- Hierarchy uses the current shared PostgreSQL geography tables and their
  composite parent keys. An arbitrary combination of individual valid
  IDs is not enough. New indexes support foreign-key lookups. This adds
  no geographic locations and makes no claim about nationwide coverage.
- Licence check, applicant authority check, and duplicate disposition use
  separate opaque event references, unlike checkbox assertions. Review
  facts require a reviewer reference and database timestamp. The owner-only
  candidate preserves referenced values; it does not verify the underlying
  events, reviewer role, or that evidence remains in force. Future adapters
  must validate all of those against the same application and current
  evidence revision. No emails, contact fields, proof secrets, licence
  numbers or document content are present here.
- A per-case lock is shared with the existing approval ledger. Revision
  numbers append in order. The latest revision, including an incomplete
  amendment or withdrawal, is used for the summary. No fallback to the
  last complete revision. A revision changing location or verified email
  reference cannot also carry completed review fields. Withdrawal is not
  reversed in this candidate. Database-owned timestamps do not substitute
  for proof verification or ordered revision numbers.
- A captured duplicate hold is sticky: no transition out of it is provided.
  This is deliberately narrower than full manual reconciliation and does
  not perform the cross-application match or decide who may clear a hold.
  Matching/claim serialization across distinct applications remains a
  separate integration requirement. No first-case changes from a second
  case are made here.
- The owner-only view omits proof/check references and reports structural
  completeness, not authority to proceed. No application role can use the
  new storage or view with the current grants. Nothing writes approvals,
  issues setup proofs, creates memberships or starts a subscription.

## Next adapter and operational gates

Keep review evidence on the Laravel primary. Resolve actual evidence event
ownership and current eligibility in the same transaction as an authorized
operation. Bind the ledger decision to the precise reviewed revision while
checking active reviewer and approved MFA assurance, under reviewed lock
order. The activation reader must independently require the current eligible
decision and evidence, never an older revision. Don't add broad runtime
grants or connect the dashboard before scoped authority and duplicate
handling are independently reviewed.

This migration is additive and forward-only. A rollback of new application
code should first keep writers unwired and preserve all historical evidence.
Deliberate geography replacement/reparenting is not part of this migration;
the composite foreign keys preserve historical parent validity and retention
of referenced rows. A future catalog maintenance path must preserve stable
historical references. Production restore rehearsal, retention and access
approval and expected-volume verification remain separate gates.

## Verification

`python3 tests/verification/stage5-setup/laravel-rehearse.py --foundation --upgrade`
uses loopback PostgreSQL, synthetic location records and separate schema
owner/runtime roles. Exercise initial and amended submissions, separate
evidence, sticky hold, withdrawal, unknown application, wrong parents,
owner-side history immutability, restricted runtime, same-case contention
and rollback. Upgrading a synthetic pre-existing lab preserves legacy
columns and leaves the ledger and evidence empty. PostgreSQL 17.12 and
PHP 8.4.27: 155 foundation tests / 1,250 assertions; new evidence and prior
ledger suites each 3 tests / 67 assertions; prior session fixture 1 test /
88 assertions. PHP syntax, Pint, PHPStan app scope, Composer validate and
locked dependency audit also passed. Hosted CI, browser,
release-volume restore/performance and independent review were not run.
