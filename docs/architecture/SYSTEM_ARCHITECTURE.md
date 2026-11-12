# System Architecture — Proposed, not implemented

## Baseline
Modular monolith: Laravel/PHP API, MySQL, Redis cache/queues, private object storage. React + TypeScript + Vite + Bootstrap web client; Tauri desktop integration and Capacitor mobile application are later delivery surfaces. These are planning decisions, not deployed components.

## Logical modules
Identity & tenant access; patient registry; test catalog/reference ranges; orders; specimens; analyzer integration and QC; results/review/approval; reports; notifications; billing; inventory; audit/operations. Each module owns its data and contracts. Cross-module access uses explicit application services or versioned events, not arbitrary writes to another module's tables.

## Data and authorization
Every tenant-owned record carries tenant context. Resolve authorization on the server for each operation, including IDOR and mass-assignment protections. Cross-organization sharing requires a separate explicit consent/authorization model. Clinical release and amended results require audit trails.

## Reliability
Use database transactions and a transactional outbox for external side effects; idempotent consumers, bounded retries and dead-letter handling. Keep PDFs in private storage and authorize downloads; QR verification must not disclose sensitive records.

## Open decisions
Deployment topology, isolation implementation, disaster-recovery region, supported analyzer protocols, key management, and clinical governance must be approved before production. See `docs/decisions/` and Master Specification.

## High availability and continuity
See [HA/BCP/DR V2 architecture](HIGH_AVAILABILITY_BCP_DR_V2.md) and the [operations runbook blueprint](../operations/HIGH_AVAILABILITY_BCP_DR_V2.md) for proposed redundant application instances, fenced single-writer database failover, durable queues, immutable backups and clinical-safe restoration. These are proposed designs, not deployed systems.

## Database engine correction
PostgreSQL supersedes any earlier MySQL baseline references in this architecture. PostgreSQL RLS, transaction-scoped tenant context, WAL/PITR and single-writer streaming replication are required design work, not deployed controls. See ADR 0002, ADR 0003 and `docs/operations/POSTGRESQL_PITR_IMPLEMENTATION_PLAN.md`.
