# LI-system comprehensive verification strategy
**Status:** Enforceable repository contract and future application-test requirements. **No application suite has run.** Applies to every module, endpoint, clinical state, UI, device adapter, deployment and change.

## Categories and evidence
| Category | Required verification | Suggested tool when code exists |
|---|---|---|
| unit | Positive, negative, boundary, property and state-machine cases | PHPUnit/Pest; Vitest |
| integration | Cross-module, queue, object storage and third-party adapter behavior | Laravel integration suites |
| api | OpenAPI contract, versioning, errors, idempotency and authorization | HTTP contract tests |
| database | Real DB migrations, FKs, transactions, deadlocks, rollback and tenant mismatch | MySQL/PostgreSQL CI service |
| security | IDOR, mass assignment, injection, session/MFA bypass, leakage and supply chain | Regression tests, Semgrep, ZAP in authorized sandbox |
| clinical | Patient matching, specimen identity, QC, reference intervals, sign-off, critical alerts, amendments | Clinician-reviewed synthetic fixtures |
| e2e | Patient registration through specimen, validation and released report | Playwright |
| frontend | Forms, loading/error states, responsive and keyboard accessibility, RTL/LTR | Vitest/Testing Library/Playwright |
| device | Approved analyzers, scanners, printers, malformed/replayed data, disconnect/recovery | Protocol simulators and hardware-in-loop |
| performance | Endpoint p50/p95/p99, throughput and query budgets | k6 |
| scalability | Peak load, 10M-account scenario modeling, tenant noisy-neighbor and queue saturation | k6 + representative data |
| reliability | Worker crash, duplicate/reordered events, Redis outage and retry bounds | Fault injection |
| recovery | Encrypted backup/PITR restore, RTO/RPO, key restoration and reconciliation | Timed drills |
| compatibility | Supported browsers, OS, desktop, mobile and print drivers | Browser/OS matrix |
| regression | Re-run affected tests plus critical-path suite on each change | CI |
| deployment | Reproducible builds, environment validation, migration expand/contract and rollback | CI/staging smoke tests |
| observability | PHI-safe logs, traces, alerts and correlation IDs | Synthetic failures |

## Test data and safety
Use synthetic patients, lab results, credentials and device messages; never put real PHI into source, CI artifacts or external testing services. Record clinician-approved expected outcomes for clinical fixtures. Do not perform penetration tests against production without explicit authorization and safe operating procedures.

## Test pyramid and cadence
Each PR: fast static checks, unit, integration, relevant security and API tests; frontend tests when affected. Each release candidate: full E2E, clinical, accessibility, device compatibility and recovery checks. Scheduled/staging: performance, soak, fault injection and independent security assessment. The exact schedule and thresholds require owners and risk review.

## Gate interpretation
A feature is not complete when tests are missing. `NOT RUN` and `BLOCKED` are not PASS. A scanner finding or coverage percentage is not proof of safety. Link every P0 requirement to executable evidence before clinical launch.
