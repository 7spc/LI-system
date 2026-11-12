# Platform Administration and Organization Provisioning — V1
**Status:** Proposed architecture; implementation not started. **Scope:** LI-System identity, tenancy, module entitlement, and organization onboarding. **Approval gates:** Security, product, clinical, privacy/legal, operations; no live PHI before S0 sign-off.

## Decisions
- One global `users.id` per person. A user may have multiple independent organization memberships. A patient clinical record is NOT a global login identity.
- Platform Super Admin is a separately assigned **platform-scoped** privilege, provisioned via a controlled bootstrap/recovery process, never public registration or tenant role assignment. At launch, the platform owner holds this role; avoid hardcoding a person or immutable single-account assumptions.
- Only Super Admin (or a future explicitly delegated, narrowly scoped platform provisioning operator) may create an organization and assign its **first** Organization Admin.
- Organization Admin controls only their tenant's configuration, staff invitations, branches and entitled modules, within delegation policy. It cannot create a new tenant, grant platform roles, self-elevate, or access other tenants.
- Organization types: `laboratory`, `medical_center`, `clinic`, `pharmacy` (latter domains deferred for initial LIS). A standalone lab is an organization with `laboratory` enabled and no unnecessary department hierarchy. A medical center can have multiple enabled modules and optional department-admin roles.
- Administrative roles do not implicitly confer clinical authority, result approval, dispensing rights, or PHI visibility. Enforce explicit clinical qualifications, relationship, purpose, record state, MFA, and separation of duties.
- Platform operations may see tenant administrative metadata but have no automatic clinical-data access. Exceptional support access needs separately approved, time-bounded, auditable authorization.

## Hierarchy and scope
`Platform Super Admin -> Organization Admin -> optional Department Admin -> Staff`. This is a delegation hierarchy, **not** automatic inheritance of clinical permissions. All role bindings are scoped to platform, tenant, module, and/or branch as applicable. One global user can be admin in one tenant and technician in another; permissions never union across tenants.

## Secure organization and first-admin provisioning
1. Super Admin authenticates with phishing-resistant MFA where supported, step-up for provisioning, and a current privileged session.
2. Create organization in `pending_activation` state with verified legal/display name, type, jurisdiction, contact, and owner/onboarding metadata. Validate uniqueness according to approved legal identifier policy; names alone are not unique.
3. Explicitly select permitted modules and subscription entitlements; standalone lab defaults to lab-only. Entitlements never grant clinical permissions.
4. Select existing global user by verified identifier or create a pending invitation; do not duplicate accounts based solely on unverified contact. Do not transmit permanent passwords.
5. Create single-use, hashed, short-lived invitation token bound to tenant, intended recipient, inviter, role, expiry, and invitation version. Send via approved notification channel without PHI.
6. Recipient authenticates or registers, verifies intended contact, completes MFA and accepts invitation; require identity re-verification on mismatches. An invite cannot be reassigned by changing URL/email.
7. In one transaction, verify inviter authority, organization state, invitation validity and uniqueness; activate membership and assign `organization_admin` with allowed branch/module scope; consume invitation; write durable audit/outbox records.
8. Activate tenant only after mandatory checks and first-admin acceptance; notify both parties. Failed/replayed/expired invitations do not grant membership.

### Additional admins and staff
Organization Admin may invite staff and assign only delegable tenant roles. Creating another Organization Admin requires an explicit platform-configured delegation policy and elevated MFA; default is **Super Admin approval required**. Never allow the last active organization admin to be removed without approved replacement/recovery. Reassigning ownership and transferring organizations require separate, step-up, dual-review workflow.

## Logical data model (proposed, pending DB ADR)
- `users`: opaque ID, global status, security_version; credentials, verified contacts, MFA, sessions in dedicated tables.
- `platform_role_assignments`: user_id, platform_role, grantor, status, timestamps; no tenant-supplied writes.
- `organizations`: id, type, legal identity fields, status, policy_version, created_by.
- `organization_modules`: tenant_id, module_key, entitlement_status, effective dates; unique(tenant_id,module_key).
- `branches`: id, tenant_id, status; composite tenant-aware FKs.
- `organization_memberships`: id, tenant_id, user_id, status, authz_version; unique(tenant_id,user_id).
- `membership_roles`: tenant_id, membership_id, role_id, optional branch/module scope; tenant-safe FKs.
- `organization_invitations`: tenant_id, recipient binding, hashed token, role/scope, expiry, consumed_at, revoked_at, inviter, version; no plaintext token storage.
- `audit_events` and transactional outbox: actor, target tenant, action, decision, request/correlation ID, time, sanitized before/after metadata.
- Separate `patient_account_links` and clinical resource grants; never derive patient access from contact matching or admin status.

## Policy and enforcement
- Deny by default. For every operation check authenticated actor, platform role or active membership, active tenant and branch, module entitlement, explicit permission, resource relationship, workflow state and required authentication assurance.
- The server resolves active tenant context from verified memberships. Client-supplied tenant/branch IDs are selectors, not authority. Tenant switch invalidates tenant-scoped caches/subscriptions and revalidates in-flight actions.
- Super Admin API endpoints are isolated from tenant admin endpoints; platform role cannot be created through ordinary tenant role APIs. Server-side policies apply to background jobs, exports, downloads and notifications.
- Permission/membership changes increment authorization versions, invalidate caches, and require authoritative recheck for privileged writes. Redis is not an authority. Avoid global cross-tenant joins for tenant-facing queries.
- Use idempotency keys and transactions for organization provisioning, invitations, acceptance and role updates; prevent duplicate tenants/admins under retries and concurrent requests.
- Preserve immutable/tamper-evident records of provisioning, grants, revocations, suspensions, recovery and emergency access.

## Proposed API contract (not implemented)
- `POST /platform/organizations` — platform provisioning privilege + step-up; idempotent create.
- `POST /platform/organizations/{id}/initial-admin-invitations` — Super Admin only.
- `PATCH /platform/organizations/{id}/status` — controlled lifecycle and audit.
- `PUT /platform/organizations/{id}/modules/{module}` — entitlement management.
- `POST /organization/invitations/accept` — authenticated recipient, verified binding, MFA, one-time token.
- `GET /me/memberships` and `POST /me/active-organization` — server-verified context.
- `POST /tenant/staff/invitations` and `PATCH /tenant/memberships/{id}/roles` — scoped, delegable tenant permissions.
All APIs require formal OpenAPI schemas, consistent 401/403/404/409/422/429 behavior, anti-enumeration, rate limits and CSRF protection for cookie-authenticated mutations.

## Mandatory negative and edge-case acceptance tests (design only; not executed)
1. Tenant Admin cannot create organization or initial admin; forged platform role/tenant ID rejected.
2. Tenant A admin cannot list/change tenant B members, branches, modules, invitations or reports.
3. Standalone lab cannot access pharmacy/clinic routes; UI hiding alone is insufficient.
4. Multi-membership user cannot carry permissions across tenant switch; stale requests rejected.
5. Invitation replay, expiry, revocation, wrong recipient, stolen token, parallel acceptance and resend invalidate appropriately.
6. Duplicate create requests and concurrent first-admin grants yield one consistent organization/membership.
7. Removed/suspended admin loses access promptly, including open sessions and queued work.
8. Tenant admin cannot grant self platform role or undelegated clinical approval; mass-assignment fields ignored/rejected.
9. Super Admin cannot read PHI solely by platform role; all exceptional access is scoped and audited.
10. Last-admin removal, ownership transfer, lost MFA and platform recovery follow approved protected workflows.
11. Privileged operations require MFA step-up and produce tamper-evident audit/outbox events.
12. Cache/queue/session-store failure does not silently bypass access checks.

## Open approvals / dependencies
Final DB engine and tenant-isolation ADR; legal organization verification; staff/doctor licensing; recovery and dual-control policy; MFA assurance; privacy and data residency; audit retention; subscription entitlement lifecycle; clinical role delegation. No code or tests are claimed by this specification.
