# ADR 0002 — PostgreSQL tenant isolation model
**Status:** PostgreSQL selected by product owner; detailed security/privacy approval pending. **Date updated:** 2026-11-12.

## Decision
Use a shared PostgreSQL cluster/schema initially with tenant-aware composite foreign keys, explicit application authorization and PostgreSQL RLS as an additional defense layer. Reconsider isolated database per tenant for regulatory or measured high-risk needs.

## Security invariants
1. Resolve organization from authenticated active membership, never from an untrusted header or request body.
2. Set tenant context **transaction-locally** from trusted server-side state. The application role is not table owner, superuser or BYPASSRLS.
3. Enable and FORCE RLS for every tenant-owned table, with policies that deny when tenant context is missing or invalid; test both reads and writes.
4. Use composite (organization_id, id) uniqueness and composite foreign keys to prevent cross-tenant relationships.
5. Apply authorization independently to APIs, background jobs, exports, storage, caches, report downloads and integrations.
6. Revalidate role/session changes and clinical state; no implicit platform administrator PHI access.
7. Separate migration/maintenance role from runtime role, with audited privileged access.
8. Validate connection pooling, transaction reuse, queue worker tenant resets, restore procedures and RLS coverage automatically.

## Risks and gates
RLS can be bypassed by owners, superusers or BYPASSRLS roles. Incorrect pool reuse or session-level context may leak tenant state. A global control-plane table may need explicitly reviewed non-tenant policies. Cross-tenant clinical exchange needs a separate lawful sharing workflow.

**Required before production:** security/DBA/privacy sign-off, executable PostgreSQL migrations, role/policy integration tests, negative IDOR and FK tests, benchmark, backup/PITR and restore evidence. Earlier MySQL-specific direction is superseded.
