# ADR 0003 — Database engine comparison and prototype
**Status:** Proposed; not approved. **Date:** 2026-11-05.
## Alternatives
- **MySQL 8/InnoDB:** Mature Laravel support and composite tenant-aware FKs; no PostgreSQL-equivalent native RLS. Application authorization and repository query scope remain critical.
- **PostgreSQL 16:** Mature Laravel support and native RLS for defense in depth; RLS requires careful connection role, per-transaction tenant context, ownership and pooling management. Bypass by superusers, table owners without FORCE RLS, or BYPASSRLS roles is a real risk.
- **Database per tenant:** Stronger logical separation but expensive connection, schema migration, analytics and restore operations.
## Executable comparison
`tests/database/mysql_tenant_isolation.sql`, `tests/database/postgres_tenant_isolation.sql`, and `scripts/test_database_isolation.sh` run under `.github/workflows/database-isolation-prototype.yml` with synthetic two-tenant fixtures. They assert MySQL rejects a cross-tenant composite FK and PostgreSQL restricts a non-owner's reads/writes via RLS. These are narrow prototypes, not complete isolation proofs. Review actual GitHub CI results before marking PASS.
## Proposed direction
Prefer PostgreSQL if the engineering team can correctly maintain transaction-scoped tenant RLS and DB role separation; otherwise retain MySQL with explicit tenant FKs and defense in depth. Final selection requires owner sign-off, backup/restore, migration and load comparison plus operational experience.
## Decision gate
Security lead, DBA/engineering lead, privacy owner and operations owner must approve; document benchmark data, test SHA, remaining risks and migration plan. No approval is implied by this document.
