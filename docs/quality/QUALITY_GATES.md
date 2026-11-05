# Mandatory quality gates — V1
**Status:** Policy baseline; only repository-contract CI is currently implemented. Do not claim unimplemented gates are enforced.

## Outcome semantics
- **PASS:** Executed on the identified commit and environment; assertion/threshold met with artifact.
- **FAIL:** Executed and failed; blocks merging/release unless a documented, authorized exception is allowed.
- **NOT RUN:** Not executed or no reproducible evidence; cannot count as passing.
- **BLOCKED:** Prerequisite, environment, owner or approval missing; cannot count as passing.
- **WAIVED:** Approved risk exception with owner, scope, expiration and compensating control; never silently converted to PASS.

## Milestone requirements
| Milestone | Required checks | Current state |
|---|---|---|
| M0 | Bootstrap, build, lint/static checks, unit/integration, DB/Redis health, migrations, CI and secret/dependency checks | NOT RUN — app absent |
| M1 | MFA/session/authorization/tenant isolation, IDOR, FK mismatch, role escalation and revocation | BLOCKED — identity design pending |
| M2 | Patient identity, duplicate review, catalog/reference versions and data classification | NOT RUN |
| M3 | Orders, specimen barcodes, custody, idempotency, concurrency and recovery | NOT RUN |
| M4 | QC, result approval, immutable amendments, report confidentiality and critical safety checks | NOT RUN |
| M5 | Device simulation/hardware-in-loop, alert escalation, billing/inventory and event failures | NOT RUN |
| M6 | Patient/clinician relationship access, accessibility, Arabic/English and supported clients | NOT RUN |
| M7 | Full regression, performance, soak, independent security review, restore and clinical/legal/ops sign-off | NOT RUN |

## Merge requirements
Required CI must be green, relevant tests must be evidenced, the requirement trace updated and `PROJECT_MAP.md` updated. Critical authorization, tenancy, clinical approval, data migrations, cryptography and audit changes require designated review. Configure branch protection after workflows are verified; a YAML file does not automatically enforce merge restrictions.

## Clinical launch hard stop
All applicable P0 requirements must have clinician-approved acceptance evidence regardless of milestone placement. No patient data or clinical operations may be used to claim production readiness based on documentation, mocks, coverage numbers or unexecuted checks.
