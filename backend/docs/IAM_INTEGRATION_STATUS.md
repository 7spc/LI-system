# IAM integration: security status

**This is an authorization service, not a complete authentication system.** No IAM HTTP endpoints are enabled.

## Server-side flow
1. Authenticate the caller using a verified Laravel guard and protected session/token.
2. Resolve the actor user ID from the authenticated principal, never from a request body.
3. Resolve organization membership from trusted server-side records.
4. Begin a database transaction using the non-owner application role.
5. Set transaction-local `li.organization_id` from the validated organization context.
6. Evaluate `OrganizationPermissionGate::allows` with required permission, module and branch.
7. Execute tenant queries in the *same transaction and connection*; commit or roll back.
8. Record an immutable security audit event for grants, revocations and sensitive reads.

**Do not treat PostgreSQL custom GUCs as proof of identity.** An SQL-injection-capable connection can set custom GUCs; parameterized queries, least-privilege DB roles and server-side checks remain mandatory.

## Known blockers before clinical use
- Laravel user provider, login, MFA, recovery, invitation redemption and session lifecycle not implemented.
- Schema migrations and RLS policy deployment against a real non-owner runtime role are not end-to-end validated.
- The initial migration lacks email/password identity credentials and verified identity bindings.
- Organization provisioning, role assignment policy and non-escalation rules need implementation.
- Permission gate requires live database tests with actual IAM migration and negative authorization cases.
- Cross-tenant role assignment integrity must be enforced with composite FKs; currently role_assignments.role_id references roles.id alone.
- Branch-wide permission semantics and global platform roles need an explicit reviewed policy.
- Audit event storage, concurrency controls, rate limiting and recovery are not implemented.
- A verified composer.lock and deployable configuration are still needed.

No PHI should be stored or processed until these blockers are resolved.
