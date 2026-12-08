# Stage 4 / BR-005: confirmed laboratory review queue

Base: merged storage-only #63, `2c1bf72af71187626e3cbdbc56a61845e7d8caf6`.
The candidate reuses the normal platform dashboard and immutable review evidence
in the main schema. It does not use the separate Stage 4 test database or import
the registration/activation rehearsal controllers. It is not a production release.

| Boundary | Contract |
| --- | --- |
| Availability | Disabled by default, and hard-disabled outside local/testing. No grant in the deployment bundle. |
| Identity | Normal separated platform login, active super-admin, verified email and completed MFA; every request (including continuation) reauthorizes. |
| Output | Current submitted evidence only; withdrawn cases, pre-confirmation cases and cases with a current valid approval are absent. A matching-license hold is labeled for review, not decided here. |
| Privacy | Opaque case ID, geography names and hold status only. No applicant, contact, licence, target organization, account, or evidence/proof references. No client scripts or caching. |
| Authorization | SQL definer uses a fixed search path and explicit, locked reads of the login epoch, actor security version and live platform role before selecting the view. HTTP remains responsible for session and MFA. |
| Audit | Every authorized page read inserts one event without application identifiers. A failed audit or query returns no page. Database transaction must commit before rendering. |
| Paging | 50 rows with a lookahead, keyset by immutable case ID; expiring encrypted cursor bound to actor/session/epoch, sent in a CSRF-protected POST. It is a live queue, not a snapshot. Restart from page one for newly eligible cases behind the boundary. |

## Verification and rollback
Use the repository's disposable loopback rehearsal:
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade`.
Only the test owner temporarily grants schema usage and the one function; it
revokes them in cleanup. No provider or service account is needed. Rollback for
this isolated candidate is flag off, revoke the narrow grant and roll back the
function migration if needed. Keep evidence and audit history.

## Before rollout
Do not add this grant to the general production runtime. Review a dedicated
least-privilege function owner/execution role and how it validates the trusted
HTTP/MFA subject: the candidate does not defend against compromise of the
explicitly granted database credential. Confirm lock order in review writers,
the query plan and time/RSS budgets on representative sparse and growing queues,
and browser/config-cache and rollback gates. Enable nothing against live data.

Next integration: provide a supported, default-off writer for verified intake
and immutable review decisions, with licence/authority checks and concurrency-safe
duplicate handling. New/existing manager and subscriptions were exercised on the
separate synthetic rehearsals, not wired into this branch. No nationwide geography,
real mail, staging, production hold/retention job, activation, or hosting change.
