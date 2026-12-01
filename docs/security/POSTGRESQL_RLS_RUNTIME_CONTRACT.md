# PostgreSQL RLS runtime contract (draft)
**Status:** PostgreSQL policy SQL delivered; no Laravel runtime integration or real-schema execution yet.

## Scope
The SQL at `backend/database/postgresql/001_iam_rls_policies.sql` enables and forces RLS on six IAM tables with organization_id. It does not protect every IAM table, and does not handle global/platform operations. Table owners, superusers and BYPASSRLS roles must not serve application requests.

## Mandatory runtime requirements
1. Authenticate the user, verify active organization membership and requested permission **before** starting the tenant DB transaction.
2. Begin transaction on a dedicated PostgreSQL connection; execute parameterized `SELECT set_config('li.organization_id', :trusted_org_id, true)` (transaction-local); run tenant queries and commit/rollback before releasing the connection.
3. The context must be a validated ULID string derived from server-side membership, not a request header/body or SQL built by concatenation. Prevent untrusted SQL execution; a client able to run arbitrary SQL could change the custom setting.
4. Fail closed on missing tenant context, revoked membership or connection errors. Revalidate context for jobs and report exports. Never use migration/owner roles for web traffic.
5. Define explicit, separately audited platform administration paths and role permissions; avoid blanket RLS bypass. Implement complete role grants only after schema review.
6. Confirm Laravel ULID PostgreSQL column representation, actual column types, pooled connections, nested transactions and migration behavior in real integration tests before applying this script.
7. Maintain tenant-aware composite foreign keys for cross-table references, independently of RLS.

## Unresolved security issues
The draft IAM schema has nullable organization_id in roles, global tables (users, organizations, permissions, role_permissions, platform_role_assignments), and incomplete tenant-role compatibility constraints. They need table-specific policies and audited privilege design. A blanket tenant policy is not safe for those tables. The SQL script deliberately does not modify them.

## Production release gates
Bootstrap Laravel, provision restricted runtime DB role, apply schema and policies in a disposable PostgreSQL instance, verify all relevant tables via pg_policies and pg_class, test IDOR/mass-assignment, pooled transaction reuse, platform roles, background jobs and cross-tenant foreign keys. No PHI use until gates pass.

## Stage 3 H2b — runtime effective check
RuntimeDatabaseBoundary adds production HTTP catalog checks for role membership/ownership/CREATE, selected ACLs and ENABLE/FORCE RLS flags. This is a defensive check, not proof of policy correctness or runtime isolation; actual tests and performance NOT RUN. See ../architecture/STAGE3_H2_EFFECTIVE_BOUNDARY.md.

## H8b catalog boundary (draft)
Runtime guard rejects unexpected RLS policy count/name/shape, destructive tenant/provisioning grants and missing/disabled named lifecycle/audit triggers. This is not semantic verification of policy/function bodies. No actual migration/grant/test execution; see docs/architecture/STAGE3_H8B_DATABASE_BOUNDARY_REVIEW.md.

## H8d identifier compatibility
Both transaction adapters accept valid lowercase/uppercase ULID syntax, strict end and first digit 0–7; use exact input in bound SET LOCAL context, not a case-folded alias. Authorization checks unchanged. Test source added, NOT RUN; see ../architecture/STAGE3_H8D_TENANT_IDENTIFIER_REVIEW.md.
