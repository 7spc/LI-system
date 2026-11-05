# Requirements-to-tests traceability
**Status:** Planned mappings; no application tests implemented.

| Requirement / family | Planned executable evidence | Priority | Current state |
|---|---|---|---|
| IDN-001..007 | Tenant lifecycle, MFA, patient link, break-glass and cross-facility negative integration tests | P0 | BLOCKED |
| CAT-001..002 | Versioned catalog, units, reference interval clinical fixtures | P1 | NOT RUN |
| ORD-001..004 | Order state machine, idempotency, add-on, cancellation and provenance tests | P0/P2 | NOT RUN |
| SPC-001..004 | Barcode uniqueness, two identifiers, custody and reprint tests | P0 | NOT RUN |
| DEV-001..003 | Protocol simulators, spoofing, malformed/duplicate messages and calibration gates | P1 | NOT RUN |
| RES-001..007 | QC, clinical sign-off, critical escalation, amendments, reports and downtime tests | P0 | NOT RUN |
| PAT-001..002 / DOC-001 | Patient and doctor access relationship negative tests | P1/P2 | NOT RUN |
| NOT-001..005 | Atomic outbox, replay, private notifications and delivery failure tests | P0/P1 | NOT RUN |
| FIN-001..003 / INV-001..003 | Ledger, reconciliation, expiry and stock movement tests | P1/P2 | NOT RUN |
| OPS-001..002 | Tenant-safe metrics, Arabic/English, RTL and accessibility tests | P1 | NOT RUN |
| PLT-001..010 | Contracts, boundaries, desktop/mobile, deployment, scale and recovery tests | P0/P1 | NOT RUN |
| SEC-001..009 | ASVS-mapped, tenant isolation, privacy, audit, supply chain and release-gate evidence | P0 | NOT RUN |

## Traceability rule
Every P0 requirement needs explicit test IDs, expected outcome, clinical/security reviewer where applicable and a linked executed artifact before clinical release. Expand family rows into individual requirement IDs as modules are implemented. The present table is a coverage plan, not a claim of verified requirements.


| PERF-REQ-01..07 | Concurrent reads, dedup, search cancellation, tenant cache isolation, safe retries, idempotent writes and clinical conflicts | P0/P1 | NOT RUN |
| PERF-DB-01..02 | Representative tenant-scoped query plans, index and write trade-off benchmarks | P1 | NOT RUN |
| PERF-UI-01..02 | Accessible skeletons, stale/error states, route splitting and virtualization | P1 | NOT RUN |
| PERF-LOAD-01 | Peak concurrency, backpressure and noisy-tenant evidence | P1 | NOT RUN |
