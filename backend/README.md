# Laravel backend — early IAM foundation

**Status: incomplete prototype. Do not deploy.** This directory is not yet a bootstrapped Laravel application: no Composer lockfile, vendor dependencies, Laravel framework configuration, executable auth endpoints, credential/session/MFA tables, clinical authorization integration, or tested migrations.

## Proposed initial migration
`database/migrations/2026_11_12_000001_create_iam_foundation_tables.php` provides a first draft of global identities, organizations, modules, memberships, branches, scoped roles, permissions and invitations.

### Important security gaps before running against real data
- Obtain sign-off for S0 and ADR 0002; review MySQL foreign key behavior and composite tenant constraints.
- `roles.organization_id` is nullable for system role templates: role assignment tenant compatibility **must be enforced** in a reviewed transactional domain service or stronger schema design. This draft alone does not enforce it.
- `role_assignments.module_key` must be checked against entitled modules by the policy service; nullable branch/module scope needs an explicit interpretation.
- Global users, contacts, credentials, MFA, sessions, audit/outbox, clinical relationships, recovery and privileged bootstrap are not implemented.
- Invitation recipient hashes are not verification of identity; use a secret-keyed digest and a separate verified-contact binding policy.
- No migration execution, rollback, load tests, security tests or Laravel boot has been verified.

## Next work
Bootstrap pinned supported Laravel version with Composer in a controlled development environment, write executable schema/integration tests against the approved DB engine, implement verified session and MFA lifecycle, platform bootstrap, invitations and tenant-scoped policy services. Do not claim production readiness until negative tests and independent security review pass.
