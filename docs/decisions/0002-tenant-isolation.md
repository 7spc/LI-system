# ADR 0002: Tenant isolation model and database integrity
**Date:** 2026-11-05
**Status:** Proposed — security/engineering/privacy approval required
**Owner:** To assign

## Context
Independent laboratories must not see or link each other's patient records. MySQL lacks PostgreSQL-style native row-level security. ORM scopes alone can be bypassed by application defects; separate FKs without tenant matching permit incorrect cross-tenant references.

## Options
A. Shared MySQL database and schema with tenant-scoped application policies, explicit scoped repositories, composite tenant-aware foreign keys/unique keys and negative tests.
B. Separate database per tenant with tenant-aware connection routing, migrations, backup, keys and operational lifecycle.
C. Hybrid isolated databases for high-risk or regulated tenants, with shared control plane and strictly separated data planes.

## Proposed decision (not approved)
Start with A for operational simplicity, but require tenant-aware constraints on relational references wherever supported, fail-closed tenant context, explicit permission checks on every request and job, tenant-safe cache keys, scoped storage, and synthetic cross-tenant integration tests. Reconsider B/C if regulatory, contractual or measured isolation needs require stronger physical boundaries.

## Security invariants
- Resolve tenant and branch from authenticated active membership; never trust client-supplied IDs as authorization.
- Validate tenant context in background jobs, integrations, exports and report access; no implicit super-admin PHI access.
- Prevent cross-tenant FK references using composite keys where feasible and explicit transaction checks where not; prove with database tests.
- Partition tenant-owned cache and object-storage paths; protect audit and outbox event context.
- Cross-tenant patient exchange must use a separate explicit, lawful grant model and must not bypass base isolation.

## Open questions
Cross-tenant clinical referrals; tenant data residency; tenant-level encryption; shared patient identifiers; backup and deletion boundaries; tenant migration/restore; large-tenant isolation and cost. No implementation until reviewers accept a concrete strategy and migration tests.

## Acceptance evidence
Reviewed ADR, concrete MySQL DDL and negative integration tests, performance/isolation tradeoff, backup/restore test plan, legal/privacy review and signed owner decision. No clinical deployment implied.
