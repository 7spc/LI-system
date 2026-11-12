# Authorization Matrix — Initial proposed baseline
**Status:** Draft requiring clinical/security sign-off. Permission names and exact policies are not implemented.

## Evaluation model
Deny by default. A request is permitted only when authenticated actor + active membership + tenant/branch scope + resource relationship + purpose of use + current clinical state + required MFA/approval all pass. Revocation is rechecked on sensitive actions. Break-glass is a separately approved, time-limited, audited exception, not a blanket role.

| Action | Reception | Phlebotomist | Lab technician | Clinical reviewer | Approving clinician | Tenant admin | Patient |
|---|---|---|---|---|---|---|---|
| Register patient | Scoped | No | No | No | No | By delegated policy | No |
| View patient demographic data | Minimum necessary | Assigned collection | Assigned work | Assigned review | Assigned care | Restricted admin only | Verified self |
| Create laboratory order | Scoped | No | Delegated only | No | By policy | No | No |
| Record specimen custody | No | Assigned | Assigned | No | No | No | No |
| Enter observation | No | No | Assigned | Review correction only | By clinical policy | No | No |
| Technical validation | No | No | Qualified by policy | Assigned | By policy | No | No |
| Release/approve clinical result | No | No | No | Only if explicitly credentialed | Authorized approver | No | No |
| Amend released result | No | No | Propose only | Review | Authorized approval | No | No |
| View released report | Assigned operational need | No by default | Assigned | Assigned | Assigned care | No by default | Verified linked self |
| Manage staff membership | No | No | No | No | No | Scoped admin | No |
| View protected audit | No | No | No | Limited clinical review | Limited clinical review | Delegated only | Own access history where approved |

**Scoped** and **Assigned** are conditional permissions, not unrestricted access. Actual staff credentials and jurisdictional rules require approval. No tenant owner or platform operator automatically receives clinical PHI access.

## Negative tests
Cross-tenant IDs, branch mismatch, revoked membership, tenant switch, patient account mislink, unauthorized result release, self-approval where disallowed, stale result version, break-glass expiry, role elevation via mass assignment, export/report IDOR, worker impersonation and privilege change during active session.

## Decisions pending
Exact roles, separation-of-duties rules, ordering clinician access, patient proxy/guardian access, emergency access, support operator access, MFA step-up for high-risk actions, branch sharing and consent.

## Platform provisioning and administration (proposed)
Platform Super Admin is a separately provisioned platform-scoped role, not a tenant role. Only it (or an expressly delegated platform operator) creates organizations and assigns the first Organization Admin. Organization Admin manages only its tenant's staff, branches and enabled modules; by default, adding another Organization Admin requires platform approval. A standalone laboratory has the laboratory module only. Administrative authority never implies PHI access or clinical result approval. See [Platform Administration and Provisioning](../architecture/PLATFORM_ADMINISTRATION_AND_PROVISIONING.md). Negative tests must include tenant-admin organization creation, initial-admin forgery, invitation replay, role escalation, tenant/module bypass and platform-admin PHI denial.

## Canonical IAM policy reference
[**IAM Foundation V2**](../architecture/IAM_FOUNDATION_V2.md) specifies proposed platform/organization/department permissions, role scope and authentication assurance. The clinical matrix above remains provisional; explicit clinical credentialing and relationship checks override administrative roles. IAM-001–IAM-016 are proposed acceptance tests, not executed evidence.
