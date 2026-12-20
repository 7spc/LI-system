# Sole platform owner recovery — operations and rehearsal

Scope: loss of both the authenticator and every one-use recovery code by the sole platform owner. The owner has chosen infrastructure-level incident recovery. This scenario has no application approver or public recovery endpoint. Laboratory review and ordinary-account recovery have separate policies.

**Readiness: procedure outline only.** No reviewed factor-replacement operation or successful rehearsal is recorded. The existence of database access alone does not demonstrate that sign-in can be restored. Leave privileged access locked if the recovery mechanism is unavailable.

## Incident handling

1. Record the incident time, affected environment, application revision and an opaque reference to the owner account in the protected operations record. Determine whether an existing recovery code is still available or a compromise is suspected. Never attach codes, secrets, database credentials or clinical data.
2. Use the infrastructure provider's established ownership process to regain authenticated control of the affected environment. Identify the exact account and realm from trusted deployment records. Verify that a recoverable backup and the matching application configuration exist before considering any state change.
3. Select the reviewed recovery procedure for the deployed revision. Record its identifier, scope, rollback point and expected identity/session effects. **Currently no such procedure has been verified for this project.** If absent, stop here and preserve the incident for engineering review. An application bootstrap, manual privilege grant or ad hoc database edit is outside the approved procedure.
4. After an approved procedure is available and has been applied, confirm fresh password and new-factor sign-in through the ordinary platform sign-in page. Verify that the old factor, recovery codes and prior sessions cannot authorize access, existing roles and tenant assignments are intact, and protected audit history remains available. Close the incident only after documenting observed outcomes.

## Disposable rehearsal when execution is authorized

| Scenario | Evidence to capture |
|---|---|
| Complete loss on an isolated synthetic owner | Application revision, procedure revision, operator, UTC time, observed sign-in outcome |
| Interrupted before replacement is complete | Owner remains protected; record the last committed step and the result of resuming |
| Repeated request after successful recovery | No second active replacement or restoration of an obsolete credential |
| Prior sessions, obsolete factors and unrelated organization | Old credentials denied; unrelated account and laboratory state preserved |
| Abort or rollback | Scoped recovery documented, no unrelated application data reverted, no obsolete authorization reintroduced |

**Next engineering dependency:** identify and review an infrastructure-specific controlled replacement mechanism. Record its runbook reference here before conducting the drill. Record PASS, FAIL or NOT RUN for each case and retain only sanitized evidence. No execution authorized by this document.
