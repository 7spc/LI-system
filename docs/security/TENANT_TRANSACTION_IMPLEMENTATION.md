# Tenant transaction runtime V1

**Status:** Standalone PHP implementation and fake-PDO tests; **not integrated with Laravel or a real PostgreSQL connection**.

`backend/app/Domain/Iam/TenantTransaction.php` wraps one PDO PostgreSQL connection in a transaction and sets `li.organization_id` using a parameterized transaction-local `set_config` call. It rejects invalid ULIDs and nested/pre-existing transactions, rolls back exceptions, and returns the callback result only after commit. All tenant queries must use the exact passed connection.

**Critical limitations:**
- The caller must authenticate, authorize and validate the active membership and derive the ULID from trusted server-side state. This class does **not** prove that context is trusted or authorize an operation.
- PostgreSQL custom settings can be modified by any session able to execute arbitrary SQL; RLS does not prevent SQL injection. Use parameterized SQL and strict DB role permissions.
- This PDO wrapper does not automatically integrate with Laravel's connection manager, ORM, jobs or request lifecycle. Using Eloquent on a different connection bypasses the intended transaction context.
- Failure during commit may leave transaction outcome ambiguous; discard unhealthy connections and reconcile idempotently. No retry is performed.
- A real PostgreSQL integration test, restricted runtime DB role, approved RLS policies and schema migration are mandatory before production.
- No physical backup, WAL/PITR, failover or clinical validation is delivered here.
