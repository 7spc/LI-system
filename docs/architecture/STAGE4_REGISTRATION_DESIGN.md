# Stage 4A — Main Admin Registration & Email Verification (design only)
Date: 2026-11-27. Baseline 0d4444aa0200f99ef935ebec180d61be7e176738, draft PR #53. Owner authorized planning continuation, not a production activation, policy waiver or approval of the proposals below.
Governing [ADR 0004](../decisions/0004-unified-platform-foundation.md): BR-005, with BR-001/002, BR-003/004, BR-013–016, BR-018–024, BR-025–028. Later BR-006–012 are dependencies/interfaces, not delivered here.

## Current source and change boundary
Laravel 12/PHP 8.3/PostgreSQL 16; existing users, organizations, organization_memberships, platform_role_assignments, organization_invitations, geography hierarchy, Provisioning, IdentityLock, OrganizationPermissionGate, Audit and browser session/CSRF/MFA. Existing invited-admin path may activate pending organizations on acceptance; public registration must not reuse it as a shortcut. WebLoginRealm currently accepts active identities only; do not extend normal IAM to pending applicants via a client-supplied role. Existing root public registration action remains disabled. No registration routes/schema/UI, credentials, approval, subscription or grants created here.

Stage 4 implementation requires Stage 2 authoritative reference availability and Stage 3 relevant identity/security verification, including agreed recovery policy and review. Geography catalog is not complete. Keep planning independent; no dependent runtime implementation or merging this design as proof of readiness.

## Proposed applicant lifecycle
| State | Entry event | Permitted behavior |
|---|---|---|
| awaiting_email_verification | Generic registration request accepted | Verify/resend only, subject to abuse controls |
| email_verified | Single-use proof redeemed | Complete applicant setup in narrowly scoped flow |
| pending_review | Verified applicant submits minimum required business details | Own status only, limited approved edits; no tenant operations |
| rejected | Stage 5 authorized decision | No operational access; appeal/reapply policy TBD |
| approved | Stage 5 atomic authorized decision | Not itself operational; subscription, membership, MFA and all other conditions must pass |
| expired / withdrawn | Reviewed expiration or applicant withdrawal | Cannot redeem obsolete proof or obtain access |

States are proposed names; keep email proof, application review, identity status, membership and subscription separate. Approval/rejection execution belongs to Stage 5. Approval requires explicit audited authorized platform actor, never email verification alone. Suspended identities must not reactivate through registration or later subscription renewal. A pending or rejected applicant cannot enter the platform realm, tenant routes, staff invitation flow, native API, directory, billing or patient data.

## Proposed registration flow
1. Public Arabic RTL service selection; initial laboratory application only, pharmacy/doctor informational pending future workflows. Server allowlists service and fields; reject client role, status, tenant ID, subscription, rank, approval and verification flags. No public Super Admin route.
2. Request email verification using normalized email and generic acceptance for eligible/duplicate/ineligible submissions. Do not disclose existing identity or platform history. Apply reviewed shared account/IP throttles, bounded queues and abuse controls. Email verification proves control of the mailbox, not professional credentials, licensing or facility authority.
3. Recommended separation: private pending application/verification records, not an active user or tenant. Do not accept a reusable password from an unverified requester and then silently activate it when the mailbox owner clicks a link (account pre-hijacking risk). After valid proof, allow the mailbox owner to set credentials in a single-use short-lived onboarding context, or define a separate reviewed authenticated existing-user path. Never overwrite existing passwords, MFA, roles or memberships. New application bound to immutable identity/proof version; exact identity materialization timing and same-email ownership rules require approval. No normal login session from email proof.
4. Verify token server-side using cryptographically random opaque token, hashed at rest, single-use, purpose/version/email/application bound, bounded expiry and attempts. Encrypted durable delivery record only where needed, with access/retention limits. Trusted configured HTTPS origin, fragment-to-POST pattern or reviewed equivalent; GET must not consume tokens, avoid logs/referrers, remove fragment before submission. Resend invalidates earlier proof; stale proof cannot revive after identity/email/status changes. Database locking, one-time consumption and audit in one transaction, no network under locks. Do not treat mail send as verification; delivery retries are at-least-once with lease/fencing and bounded cleanup.
5. Complete verified applicant's minimum metadata: proposed service, display name, contact name and confirmed email, selected governorate/district/subdistrict IDs with server-side hierarchy validation. Use existing shared reference IDs, not guessed geography or duplicate lists. Do not collect national IDs, licenses, documents, health data or unnecessary address fields until approved purpose/retention/security rules. If a location is missing, block completion or use a separately reviewed reconciliation path, never invent an ID.
6. Submit for review and allow applicant to see only their own case status via separately reviewed restricted context. No active tenant, staff role or entitlement in Stage 4. Stage 5 will establish one main-admin ownership, approved organization and one effective entitlement under transaction and unique constraints.

## Proposed data and API boundaries (not schema or public contract)
Use dedicated registration module behind explicit service contracts; reuse existing identity/audit/geography services through reviewed interfaces. No new general RLS bypass, broad user writes or owner connection for web. Candidate private application records with stable ULID, normalized contact reference, minimal metadata, state/version/expiry, timestamps and idempotency scope; hashed verification proof records and encrypted outbox/lease metadata. Do not store passwords in plaintext, raw tokens in audit, or identity documents. Design dedicated least-privilege interfaces before adding grants. No global tenant context or cross-tenant queries for pending applications. Distinguish public intake from additional-lab applications bound to a signed-in manager. Scope retries to the application; facility deduplication still requires a reviewed rule. Candidate indexes: normalized email lookup with controlled access, state/created_at/id for later bounded review queue, token identity/expiry, delivery availability; assess actual query plans before selection. Existing organizations geography FKs remain authoritative at approval.

| Candidate API | Proposed behavior |
|---|---|
| POST /api/v1/registration/request | Generic 202; validate allowlisted input, CSRF and rate limits |
| POST /api/v1/registration/resend | Generic 202; cooldown and proof rotation |
| POST /api/v1/registration/verify | Consume valid proof once, restricted onboarding context, generic invalid/expired error |
| POST /api/v1/registration/submit | Bound verified context, minimal validated metadata, idempotent pending-review submission |
| GET /api/v1/registration/status | Owner-bound limited status; no lookup by arbitrary email/case ID |

All paths, response schemas, proof lifecycle, session binding and errors are proposals. They do not exist in current OpenAPI/runtime. Public GET presentation must not mutate state; post-only mutations with CSRF, no secrets in URLs/logs, no store headers and safe UI on JS-disabled clients. No approval endpoint in Stage 4. Review exact errors/timing for enumeration, status access and idempotency-key ownership.

## Audit, failure and rollback
Plan events registration.requested (redacted), verification.issued, verification.completed, registration.submitted, verification.expired/invalidated; determine safe logging of abuse/failure without leaking PII or allowing audit flooding. Existing Audit is insert-only to normal runtime; Stage 7 supplies read boundary. State-changing accepted decisions and audit/outbox must be atomic; no silent activation on audit failure. Bounded retries, stale worker detection, metrics without email/token, queue lag and redacted correlation. Feature default off, additive migrations and compatible legacy invite flow; rollback must disable new intake while safely expiring proofs, preserve pending records/audit and never make a pending applicant active. No automatic migration or destructive cleanup. Retention and consent need product/security/privacy approval.

## Decisions still needed (not approved by this design)
- Existing ordinary identity already owns or belongs to a lab: can it apply for a second independent system? Explicit authenticated association versus separate identity; no automatic merge or duplicate owner. Platform-history identities always excluded from ordinary registration.
- Identity creation timing, exact verified onboarding authentication and MFA timing; require confirmed MFA before any operational access. Need formal approval for pre-approval status access without ordinary active session.
- Required applicant/business/license fields, authoritative facility proof, legal/privacy retention, reapply/rejection/withdrawal and operator responsibility; no professional eligibility inferred from email.
- Exact proof/attempt/cooldown/expiry and application retention thresholds, mail domain/key custody, delivery operations and status privacy. No production defaults chosen.
- Geography completeness and missing-location handling; Stage 5 plan/entitlement and ownership invariants; Stage 6 delegated account policy. Pricing/rank/slot limits remain in ranking proposal, not Stage 4.
- H5c independent MFA authorities and remaining Stage 3 gates must be resolved separately; this design does not authorize them.

## Acceptance plan — planned, no executable tests authored in this docs increment
| Requirement | Required negative / concurrency evidence |
|---|---|
| BR-005 | Verify/unverified/expired/used/resend races; cannot submit or operate before correct proof and review; audit failure rollback |
| BR-001/002, BR-003/004, BR-025–028 | Reject platform history, forbidden client role/status fields, native and direct URL access; no privilege escalation; CSRF/throttling and generic/timing responses |
| BR-013/014 | Other applicant ID or stolen idempotency key cannot disclose or mutate case; pending account no tenant data or membership |
| BR-018–024 | Invalid/mismatched geo parent chain, absent catalog entries; approved mapping and indexed bounded lookup evidence |
| BR-015/016 | Append-only redacted event evidence, no credentials/tokens/PHI, atomic failure/replay behavior |
| Stage 5 interface | Parallel submissions and approval handoff preserve one-owner/one-entitlement policy; no activation on email proof; existing invitation and suspended identity regressions |

Phases: 4A design/policy review (current); 4B approved schema and restricted interfaces; 4C verification/outbox/identity onboarding; 4D gated public UI/status and OpenAPI; 4E adverse/concurrent/browser/performance verification and independent review. 4B onward BLOCKED until applicable upstream gates and design decisions approved. Every behavior change must include tests without weakening existing tests. All tests NOT RUN; no code, CI, schema, grants, feature flags or actual data changes. No implementation or release claim.

## Stage 4A.2 follow-up
See [registration policy decision packet](STAGE4A_REGISTRATION_POLICY_REVIEW.md) for recommended R4-01–08, including the proposed refinement to defer reusable credentials and normal identity creation until approval rather than during verified intake. It is not yet approved and supersedes no existing implemented behavior. Stage 5 must implement controlled setup and apply the approved term start at successful activation; no route or schema implemented. All tests NOT RUN.

## 2026-12-01 — Owner approval for laboratory application review

Baseline `6cde832ed0ddc1e9ac55ff8b4bfc0c6950581c5d`. BR-005 and Stage 5 handoff: see [approved manual review, decision fields and post-approval state](STAGE4A_REGISTRATION_POLICY_REVIEW.md). Remaining policy choices and upstream implementation gates stay open. Documentation only. Tests NOT RUN. Rollback: revert this documentation change and retain decision history.


## 2026-12-01 — Additional laboratory from a manager account

Parent `2b5c3701b8782698fc7d268d4c617214f3c243ea`. [Application flow and acceptance cases](STAGE4A_REGISTRATION_POLICY_REVIEW.md#additional-laboratory-from-an-existing-manager-account). Independent facility review, tenant membership and effective subscription for each laboratory, with a shared ordinary identity. Design only; no runtime implementation, migration or test execution. Stage 3 gates remain open.
