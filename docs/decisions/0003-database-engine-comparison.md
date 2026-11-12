# ADR 0003 — PostgreSQL as LI-System database engine
**Status:** Product owner selected PostgreSQL on 2026-11-12; security/DBA/privacy/operations implementation sign-off remains open. **Decision:** PostgreSQL is the canonical relational database for LI-System. MySQL is an evaluated alternative only, not a supported production target.

## Rationale
PostgreSQL supports Laravel, transactional consistency, composite tenant-aware keys, native row-level security (RLS), WAL-based point-in-time recovery and streaming replication. RLS is defense in depth, **not** a substitute for application authorization or tenant-safe FKs.

## Required design
- PostgreSQL 16+ compatible deployment, exact supported version pinned after provider review.
- Every tenant-owned table includes organization_id with composite tenant-aware foreign keys where appropriate.
- Dedicated non-owner application role without BYPASSRLS; FORCE ROW LEVEL SECURITY on tenant-owned tables where feasible; connection pooling and transaction-scoped tenant context reviewed.
- Tenant context must be derived from authenticated membership on the server. SET LOCAL context within a transaction; no client-supplied tenant setting as authorization. Explicit deny when context absent.
- Privileged migrations use separately controlled credentials. No general-purpose superuser or table owner for web requests.
- PITR uses physical base backups and continuous WAL archive; pg_dump logical backups are supplementary and do not provide WAL PITR.
- Restore and failover require integrity checks, single-writer fencing, audit and clinical sign-off.

## Remaining approvals and evidence
Security, DBA/engineering, privacy/legal and operations must approve RLS policy design, tenant context propagation, provider residency, benchmark results, backup/restore and rollback tests before PHI go-live. Existing MySQL isolation fixtures remain historical comparative tests; PostgreSQL tests become release-blocking. This ADR records the owner's database choice, **not** proof of production readiness.
