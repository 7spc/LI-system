# Database Design — Conceptual baseline

No migrations or database schema have been implemented. This is an entity inventory, **not** a finalized DDL specification.

| Domain | Candidate entities | Critical invariants |
|---|---|---|
| Identity | tenants, branches, users, memberships, roles, permissions | Tenant-scoped membership and audited privilege changes |
| Patients | patients, identifiers, patient_links | Controlled deduplication, no automatic cross-tenant joins |
| Catalog | tests, panels, reference_ranges, units | Version ranges and reference data used at result time |
| Orders | orders, order_items | Immutable clinical history for material transitions |
| Specimens | specimens, custody_events | Traceable chain of custody |
| Instruments | devices, device_messages, qc_runs | Idempotent ingestion, quarantine untrusted data |
| Results | observations, result_versions, approvals | Released results immutable; amendments create versions |
| Documents | reports, report_versions | Private storage, authorization, retention |
| Notifications | outbox_events, delivery_attempts | No PHI in unsafe channels; retries and audit |
| Finance | invoices, payments | Reconciliation and scoped access |
| Inventory | stock_items, lots, stock_movements | Traceable stock changes |
| Audit | audit_events | Tamper-evident operational/clinical history |

## Design gates
Specify primary/foreign keys, unique indexes, tenancy constraints, transaction boundaries, retention, encryption, migration rollback and backup/restore testing before writing production migrations. Use minimum-necessary PHI in every table and log.

## Canonical IAM schema reference
[**IAM Foundation V2**](IAM_FOUNDATION_V2.md) defines the proposed normalized IAM logical schema, constraints and indexes. This supersedes the abbreviated identity entity inventory above for future implementation planning. No executable DDL or migrations exist; ADR 0002 and S0 approvals remain required.

## Database engine decision (2026-11-12)
PostgreSQL is the canonical relational engine selected by the product owner; see [ADR 0003](../decisions/0003-database-engine-comparison.md) and [ADR 0002](../decisions/0002-tenant-isolation.md). The existing Laravel IAM migration is an unexecuted draft and **does not enable PostgreSQL RLS**. Schema and policies require PostgreSQL integration tests and formal security/DBA/privacy review before clinical deployment.
