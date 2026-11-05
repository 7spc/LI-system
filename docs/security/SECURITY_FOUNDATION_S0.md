# S0 — Security Foundation V1
**Status:** Proposed for approval; not implemented, audited or certified. **Scope:** LI-system multi-tenant LIS. **Owners required:** Engineering, security/privacy, clinical safety, operations and Iraqi legal counsel.

## Purpose and boundary
S0 establishes **design decisions and executable acceptance criteria**, not a claim that controls exist. Low-risk M0 scaffolding may proceed in parallel; no patient data schema, privileged clinical approval or production use until applicable decisions are approved.

## Decision gates
| Gate | Required decision | Evidence | Owner | Status |
|---|---|---|---|---|
| S0-01 | Tenant data isolation and cross-tenant sharing | Accepted ADR 0002, database constraint strategy, adversarial test plan | Engineering + security | Open |
| S0-02 | Staff identity, MFA, recovery and session revocation | Threat review, lifecycle sequence, negative tests | Security + product | Open |
| S0-03 | RBAC/ABAC/relationship and branch permissions | Signed authorization matrix, deny-by-default tests | Clinical + security | Open |
| S0-04 | PHI classification, lawful basis, residency, retention | Field inventory, key/backup rules, legal review | Privacy + legal | Open |
| S0-05 | Clinical integrity and protected audit | Approval separation, append-only/versioned records, audit export/retention plan | Clinical + security | Open |
| S0-06 | Secrets, workload access, encryption and rotation | Key hierarchy, rotation/revocation drill plan | Operations + security | Open |
| S0-07 | Secure SDLC and CI enforcement | Required checks, protected branches, review rules | Engineering | Open |
| S0-08 | Threat model and abuse cases | Threat register with owners, likelihood/impact and residual risks | Security | Open |
| S0-09 | Incident response and tested recovery plan | Tabletop scenario, backup/restore acceptance | Operations + privacy | Open |
| S0-10 | Test matrix and launch security gates | Linked requirement IDs, executable negative test cases | QA + security | Open |

## Non-negotiable controls
- Server-side authentication and authorization for every sensitive request, background job, export, report and integration.
- Explicit tenant and branch scoping; client-provided tenant IDs never confer access. Tenant-safe referential integrity, not only ORM filters.
- MFA for privileged staff; account and session revocation; rate limiting and credential-abuse monitoring.
- Clinical state transitions use authoritative transactions, concurrency checks, approval controls, immutable version history and protected audit.
- Minimize PHI; no PHI in URLs, ordinary telemetry, public QR checks or unsafe notifications.
- Encrypt transport and storage; restrict service credentials and backups; document key custody, recovery and rotation.
- Verify outbox/idempotency, fail-safe behavior and disaster restoration; no zero-loss or zero-downtime promises.

## Exit criteria
All ten gates have named accountable reviewers and recorded approval or explicit blocker; high-risk decisions resolved before dependent code; tests mapped to requirements and milestones; repository policies updated. **No security or clinical certification is implied.**

## References
Master Specification V1, Implementation Blueprint V1, `ZERO_TRUST_ARCHITECTURE.md`, `THREAT_MODEL.md`, `SECURITY_TEST_MATRIX.md`, ADR 0002, and `docs/operations/DISASTER_RECOVERY.md`.
