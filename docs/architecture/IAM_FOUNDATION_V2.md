# IAM Foundation V2 — Canonical Identity, Membership, Authentication and Authorization Contract
**Status:** Proposed, not implemented, not approved. **Scope:** M1 identity/tenancy and platform provisioning. **Priority:** P0 security baseline. **Owners:** Engineering, security, product; clinical/privacy approval for clinical access and PHI. **Related:** `PLATFORM_ADMINISTRATION_AND_PROVISIONING.md`, `AUTHORIZATION_MATRIX.md`, ADR 0002 and S0 gates 01–03.

## 1. Binding design decisions
1. Global `users` identity is independent of tenant-scoped clinical `patients`. No automatic linkage from email, phone or names.
2. Canonical membership model: `users -> organization_memberships -> role_assignments -> roles -> role_permissions -> permissions`; `membership_branch_access` and role assignment scope explicitly restrict branch/module. **Supersedes the blueprint's simplified `memberships.role` column proposal.**
3. Super Admin is a platform-scoped role, provisioned only by controlled bootstrap/approved recovery, not by tenant APIs. Only Super Admin creates organizations and their first Organization Admin; no implicit PHI access.
4. Standalone laboratory is an organization with only `laboratory` module entitlement. Medical-center module expansion requires platform approval; entitlement is not clinical permission.
5. Authorization is deny-by-default and combines actor state, authentication assurance, active tenant/branch, module entitlement, delegated role permission, patient/resource relationship, purpose and clinical workflow state.
6. Database engine/DDL remains blocked by ADR 0002 approval. The following is **logical schema**, not executable migrations.

## 2. Canonical logical schema and constraints
| Entity | Required attributes | Uniqueness / integrity |
|---|---|---|
| `users` | opaque id, status(active/locked/disabled), security_version, created_at | PK id; never recycle IDs |
| `user_contacts` | user_id, kind(email/phone), normalized_value, verified_at, primary_flag | verified-login uniqueness policy, review shared phone/proxy edge cases |
| `user_credentials` | user_id, type, password_hash/credential_ref, updated_at | Argon2id password hash; no plaintext secrets |
| `mfa_methods` | user_id, type, encrypted secret/public key ref, verified_at, revoked_at | per-user enrollment and recovery rules |
| `auth_sessions` | opaque hashed session identifier, user_id, created_at, last_seen_at, expires_at, revoked_at, assurance, security_version | indexed active sessions; server-side invalidation |
| `platform_role_assignments` | user_id, role, granted_by, granted_at, revoked_at | platform-only write path, audited |
| `organizations` | tenant_id, type, status, legal/display name, policy_version | PK tenant_id; lifecycle transitions enforced |
| `organization_modules` | tenant_id, module_key, entitlement_status, effective_from/to | unique(tenant_id,module_key) |
| `branches` | tenant_id, branch_id, status | unique(tenant_id,branch_id) |
| `organization_memberships` | tenant_id, membership_id, user_id, status, authz_version | unique(tenant_id,user_id); composite tenant-safe references |
| `membership_branch_access` | tenant_id, membership_id, branch_id | composite FK to membership and branch in same tenant |
| `roles` | role_id, tenant_id nullable, key, delegable, status | platform/system templates protected; tenant roles unique within tenant |
| `permissions` | permission_key, category, sensitivity | unique immutable permission key |
| `role_permissions` | role_id, permission_key | unique(role_id,permission_key) |
| `role_assignments` | tenant_id, membership_id, role_id, branch_id nullable, module_key nullable, granted_by, revoked_at | role tenant compatibility, composite tenant FKs, explicit scope |
| `organization_invitations` | tenant_id, recipient binding, token_hash, role/scope, expires_at, consumed_at, revoked_at, version, invited_by | one-time, replay-safe, no token plaintext |
| `patient_account_links` | tenant_id, patient_id, user_id, verification evidence, status | independently verified, tenant-safe |
| `resource_access_grants` | tenant_id, subject, resource, purpose, expiry, issuer | no cross-tenant grants without separate approved exchange |
| `security_audit_events` | event id, actor, tenant, action, outcome, request_id, timestamp, sanitized context | append-only/tamper-evident, privacy retention policy |
| `outbox_events` | event id, aggregate, payload redacted, delivery state | transactional with state changes |

Use explicit indexes for (tenant_id,user_id,status), (tenant_id,membership_id), (tenant_id,branch_id), role assignment scope, invitation token hash/expiry, session user/expiry and audit actor/tenant/time. Benchmark cardinality and query plans; never assume global indexes alone suffice. FK constraints and deletion/retention depend on DB ADR. No automatic cascades that erase clinical audit.

## 3. Authentication policy and lifecycle
- Web: Laravel session auth with Secure, HttpOnly, SameSite cookies, CSRF protection, HTTPS/HSTS, session ID rotation after login and privilege changes; no long-lived JWT in browser localStorage.
- Credentials: Argon2id with calibrated cost, breached-password screening where lawful/available, generic errors, anti-enumeration, throttling by account+IP+device risk; avoid permanent denial-of-service lockouts.
- Enrollment: self-service patient registration does not grant clinical record access; staff receive scoped invitation from authorized admin; first Organization Admin only via platform invitation. Verify contact before binding.
- MFA: required for staff and privileged accounts; passkeys/WebAuthn preferred, TOTP fallback. Step-up for platform provisioning, role elevation, sensitive recovery and high-risk clinical actions. Recovery codes hashed and single-use; recovery requires audited risk checks and never SMS alone for privileged roles.
- Sessions: configurable idle and absolute expiration by risk class; revalidate account status and authz/security version, revoke on compromise, recovery, suspension or privileged removal. Server-side revocation is authoritative; log out all sessions after high-risk credential reset unless approved exception.
- Password reset: opaque random token stored hashed, short-lived, single-use, invalidated after use; generic response and rate limiting; do not reveal account existence.
- Native mobile later: OAuth 2.0 authorization-code+PKCE with OIDC-capable authorization server, rotating refresh tokens/reuse detection and OS secure storage; do not treat Sanctum as a full OAuth server.
- API/integration service identities: separate scoped non-human principals with secret rotation, tenant/module bounds, least privilege and audit; no shared staff passwords.

## 4. Authorization decision algorithm
1. Authenticate session/token and validate user status, security version, session assurance and revocation.
2. For platform endpoints, verify explicit platform role and step-up; **never** use tenant roles as platform authority.
3. For tenant endpoints, resolve active membership from trusted server state; require active organization, active membership, branch authorization and module entitlement.
4. Verify explicit permission through role assignments restricted by tenant, branch and module; do not union roles across tenants.
5. Check resource tenant/branch ownership, patient relationship, purpose, clinical state, separation of duties and any required reauthentication.
6. Recheck mutable security and clinical state inside transaction for high-risk writes; use optimistic version/locking and idempotency keys.
7. Deny by default; 401 for missing authentication, 403 for forbidden, 404 for resource non-disclosure, 409 for stale/conflict, 422 validation, 429 throttling. Audit sensitive allows and denials without PHI leakage.
Use Laravel middleware for session/context, policies for resource checks and domain authorization services for clinical invariants; protect queues, exports, files, background jobs and websocket subscriptions too.

## 5. Administrative permissions (proposed)
| Capability | Super Admin | Organization Admin | Department Admin | Staff |
|---|---|---|---|---|
| Create organization | Allow with step-up | Deny | Deny | Deny |
| Assign first Organization Admin | Allow with step-up | Deny | Deny | Deny |
| Enable paid/clinical modules | Platform policy | Request only | Deny | Deny |
| Suspend organization | Platform policy + audit | Deny | Deny | Deny |
| Invite ordinary staff | Via controlled support policy | Allow in own tenant | Only if delegated in department | Deny |
| Assign ordinary roles | Via controlled support policy | Only delegable roles in tenant | Only delegable departmental roles | Deny |
| Add Organization Admin | Platform approval default | Request only | Deny | Deny |
| Manage branches | Platform policy | Own tenant | Assigned branches only | Deny |
| Read patient PHI | Deny by platform role | Deny by admin role | Deny by admin role | Only separate clinical grant |
| Approve results | Deny by platform role | Deny by admin role | Deny by admin role | Explicit qualified clinical grant only |
| View security audit | Scoped platform security metadata | Scoped tenant administrative audit | Delegated subset | Deny unless explicitly allowed |

A user may hold both an admin role and a separately verified clinical role; authorization must evaluate each grant independently. Last-admin removal, ownership transfer, break-glass, and privileged recovery require protected workflows and recorded review.

## 6. API contract candidates (OpenAPI 3.1 required before coding)
| Method / path | Principal | Preconditions | Result |
|---|---|---|---|
| POST `/api/v1/auth/login` | Public | Rate limit, MFA challenge | Authenticated session or challenge |
| POST `/api/v1/auth/logout` | Authenticated | CSRF | Revoked current session |
| POST `/api/v1/auth/recovery/request` | Public | Anti-enumeration | Generic accepted |
| POST `/api/v1/auth/recovery/complete` | Token holder | Single-use verified token | Credential reset + session response |
| GET `/api/v1/me/memberships` | Authenticated | Active account | Authorized memberships only |
| POST `/api/v1/me/active-organization` | Authenticated | Active membership and branch | Rotated/updated trusted context |
| POST `/api/v1/platform/organizations` | Super Admin | MFA step-up, idempotency | Pending organization |
| POST `/api/v1/platform/organizations/{id}/initial-admin-invitations` | Super Admin | Verified tenant and recipient | Invitation issued |
| POST `/api/v1/invitations/accept` | Verified recipient | MFA, token validity, transaction | Activated membership |
| POST `/api/v1/tenant/staff/invitations` | Organization Admin | Tenant scope, delegable role | Scoped invitation |
| PATCH `/api/v1/tenant/memberships/{id}/roles` | Authorized admin | Delegation, MFA for elevation, version | Audited role change |
| POST `/api/v1/auth/sessions/{id}/revoke` | Account owner or authorized security | Reauthentication as needed | Session revoked |
Canonical routes are versioned under `/api/v1`; the earlier unversioned provisioning paths are **illustrative aliases only, not an additional API**. Request/response schemas, error envelopes, CSRF, throttles, idempotency, and authorization annotations must be supplied in executable OpenAPI.

## 7. State machines and concurrency
- Organization: `pending_activation -> active -> suspended -> closed` with explicit permitted reinstatement and retention rules.
- Invitation: `pending -> accepted | expired | revoked`; compare-and-swap/transaction ensures one acceptance, including concurrent requests.
- Membership: `invited -> active -> suspended | revoked`; reactivation requires authorized review.
- Role changes: optimistic version checks, privilege delegation validation, security-version increment and cache/session invalidation in transaction/outbox.
- Tenant switch: only server-verified context; invalidate previous tenant-scoped client caches, websocket subscriptions and stale in-flight requests. One active tenant per browser session for initial release.
- Loss of Redis/session backend: fail closed for unverified privileged access; no fallback to trusting client claims.

## 8. Acceptance tests and traceability (NOT EXECUTED)
| ID | Required test |
|---|---|
| IAM-001 | Super Admin bootstrap restricted; tenant user cannot self-grant platform role |
| IAM-002 | Platform Super Admin creates lab and first admin; lab-only entitlement |
| IAM-003 | Lab Admin cannot create tenant, grant platform role or approve result by admin role |
| IAM-004 | Tenant A cannot enumerate or access tenant B users, branches, invites, reports or files |
| IAM-005 | Same global user holds different roles in two tenants without permission leakage |
| IAM-006 | Branch/module mismatch denied at API and storage/job layers |
| IAM-007 | Invitation wrong recipient, replay, expiry, revocation, concurrent acceptance rejected |
| IAM-008 | Login throttling, enumeration protection, password reset token reuse blocked |
| IAM-009 | MFA enrollment/recovery/step-up and session fixation/revocation tested |
| IAM-010 | Membership suspension and role revocation take effect during active sessions |
| IAM-011 | Mass-assignment, IDOR/BOLA, forged context, stale version and race attacks denied |
| IAM-012 | Patient account linking never inferred from shared phone/email |
| IAM-013 | Admin and platform roles alone cannot view PHI or approve clinical results |
| IAM-014 | Audit and outbox persist for provisioning and role changes; no secret/PHI leakage |
| IAM-015 | Last-admin protection, platform recovery and organization ownership transfer controls |
| IAM-016 | Redis/DB/session failures fail closed; load and cache invalidation benchmarked |
All tests require actual fixtures, automated CI execution, security review and documented outcomes before `Verified` status.

## 9. Gates and delivery sequence
- **Before migrations:** approve ADR 0002 and canonical keys/FKs, security owners, MFA/recovery policy, clinical delegation and PHI/legal policy.
- **M0:** Laravel/React scaffold, CI, contracts, no patient data.
- **M1:** migrations, identity/session/MFA, platform bootstrap, organizations/memberships, invitations, role engine, audit, negative tests.
- **Before clinical go-live:** clinical permission sign-off, patient identity linking, independent penetration review, restore drills and S0 evidence.
This document is a design contract, **not proof of working authentication, authorization or passed tests**.
