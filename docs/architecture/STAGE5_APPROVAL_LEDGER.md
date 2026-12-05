# Stage 5 — laboratory approval ledger storage candidate

Status: **unwired additive migration for review; synthetic tests only**. Parent
`8f95a4f96db4a2f00fe1dfca8ed1dafbe95a2690`; main at
`63450eb0bd5f2a74ab42d697a131ac2cc69215ac` when work began.
Requirements: ADR 0004 Stage 4/5 and
[the approved initial subscription effective date](SUBSCRIPTION_RANKING_REQUIREMENTS.md#2026-12-01--initial-subscription-effective-date).

## Contract and scope

The reviewed-plan handoff fixture proved the need for a decision on the same
primary. The draft dashboard #61 uses a different synthetic database, so this
migration neither reads from it nor imports its fixtures. The new
`lab_registration` schema is in the real Laravel migration directory, but only
a schema owner can use it here. Nothing calls it at runtime. No grants, public
routes, operational state changes, data imports, email, or feature switches
are added. The ordinary database role cannot read either table or the view.

- An immutable application binding has a unique target-lab reference. An
  existing ordinary manager and their first lab must be supplied together;
  the first lab cannot be the target. A new-manager case has neither field
  and deliberately stores no contact, licence scan, credential or patient
  data. These references alone prove no identity, legal authority, or access.
- A decision row is simultaneously the audit entry: stable reviewer and
  operation references, revision, disposition and database-assigned time.
  A plan requires an explicit tier and term. This only records the reviewed
  labels; it defines no plan quotas, prices, entitlements or charges.
- One application serializes append operations on its binding row. The
  sequence is approval → invalidation → new approval (if separately reviewed).
  The current projection selects the newest event, **including**
  invalidation. Never use a query filtered to approved rows before taking the
  newest revision. Approval still means pending setup and does not start a
  subscription. An invalidation here is of approval for setup, not a command
  revoking an already activated laboratory.
- A unique operation ID prevents a second event for one accepted operation.
  The storage rejects duplicate/conflicting submissions; it does not yet
  implement retry-as-success. The future writer must compare the original
  case, revision, actor and payload before returning an old receipt.

## Follow-on integration and review

The next adapter needs to bind to verified and current Stage 4 application
evidence (legal reviewer checks, licence/issuer hold disposition, locality
and verified applicant binding). No nationwide directory or ongoing licence
validity is inferred. Use the same primary transaction to lock the
application/binding, resolve an exact decision revision and recheck actor
eligibility (current platform authority and recent MFA for the decision
writer; current ordinary identity and authorized fresh MFA for the existing
manager). For enrolment require the separately reviewed setup proof and
successful enrollment. Bind any plan catalogue version once catalogue
semantics are agreed. Before writing real membership, lock and recheck
the exact target and existing first-lab authority, then write entitlement,
membership and audit together. Do not use the review view to grant access;
the activation read needs an indexed lookup for one case under the same
transaction/lock protocol. Neither an old row nor a stale receipt grants
anything. The invitation flow is not a fallback.

Define and review schema-owner isolation, separately constrained workload
grants/functions, lock order, retry behavior, cross-tenant evidence, and audit
retention before a route is connected. New schema rows never hold applicant
contact data; the separate rejected-application retention policy does not
authorize deleting this ledger. Before release, review what happens to linked
references on archival or expiry. The schema owner can change database DDL;
append-only constraints are not a claim of protection from that owner.

Production gates still include independent review, exact-head required CI, a
representative-volume migration and a populated restore/recovery rehearsal.
Rolling back an unwired candidate means keeping it unwired. Keep any
committed audit history; the migration is forward-only. Do not run migrate
rollback against populated approval history. No rollback or restore on
production was attempted.

## Evidence

| Command | Result and scope |
| --- | --- |
| `python3 tests/verification/stage5-setup/laravel-rehearse.py --upgrade` | PostgreSQL 17.12 / PHP 8.4.27. Additive migration preserved the reference, name, status and policy version of one synthetic pre-existing lab; the new ledger was empty. Ledger: 3 tests / 67 assertions. Prior Laravel session fixture: 1 test / 88 assertions. |
| `python3 tests/verification/stage5-setup/laravel-rehearse.py --foundation` | Passed: 155 foundation tests and 1,250 assertions; explicit ledger and session tests run separately. |
| `php vendor/bin/phpstan analyse --no-progress --memory-limit=512M` (backend) | Passed, standard app scope. |
| `composer validate --strict --no-check-publish`, `composer audit --locked` (backend) | Passed; no current advisories reported for the locked set. |
| `php -l`, `php vendor/bin/pint --test` (changed PHP files), `git diff --cached --check` | Passed. |

The rehearsal runs on an isolated loopback cluster under separate database
roles. New tests cover case binding, denial to the ordinary role, per-case
lock contention, rollback, timestamp ownership, version transitions and
immutable history. Not run: deployed writer authority, browser integration,
production-scale tests, backup restore, hosted CI and deployment.
