# Laravel PostgreSQL tenant context adapter

**Status:** Adapter and fake-connection contract tests only. Laravel is not installed or bootstrapped in the repository, and no live PostgreSQL/Laravel integration test has been executed.

`backend/app/Domain/Iam/LaravelTenantTransaction.php` accepts an injected Illuminate database connection and executes a caller-supplied operation within one PostgreSQL transaction. It validates a trusted organization ULID, rejects MySQL and pre-existing transactions, and binds a transaction-local `li.organization_id` setting before the operation. It does not automatically make arbitrary Eloquent model calls tenant-safe.

## Required production integration
- Bootstrap Laravel with a pinned supported version, Composer lockfile and configured `pgsql` connection.
- Bind this service in a reviewed Laravel service provider to the intended PostgreSQL connection.
- Resolve active organization from an authenticated, verified membership and enforce operation-level authorization before invoking this adapter. Never trust a client-provided organization identifier.
- All scoped Eloquent/Query Builder queries must use the **same connection and transaction** as the callback. Audit connection names, read replicas, queued jobs and lazy-loaded relations.
- Provision a non-owner, non-BYPASSRLS runtime DB role and apply reviewed FORCE RLS policies to every tenant-owned table. Verify grants and global/platform IAM policy separately.
- Integration-test RLS, cross-tenant FK checks, transaction rollback, connection reuse/pooling, nested transactions and revocations on a real PostgreSQL instance.
- Do not automatically retry clinical writes without idempotency keys and reconciliation. A successful callback is not proof of durable commit until the enclosing transaction returns.
- PostgreSQL custom settings are mutable by clients that can execute SQL: RLS is defense in depth, not protection from arbitrary SQL injection.

This change does not deliver physical backups, WAL/PITR, a live restore drill or HA deployment.
