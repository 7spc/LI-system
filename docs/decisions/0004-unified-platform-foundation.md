# ADR 0004 — Unified platform foundation
Date: 2026-11-24
Status: Owner-directed product requirements; technical design and implementation pending review.

## Scope and precedence
Supersedes client-surface decisions in ADR 0002 (cross-platform API-first) and desktop scope in ADR 0003 (Keycloak native identity). Preserve historical documents, existing Laravel/PostgreSQL runtime, FORCE RLS, browser session/CSRF/MFA, versioned API, modular monolith, and all AGENTS.md gates. No runtime change in this ADR.

## Requirements and acceptance criteria
| ID | Requirement | Future verification |
|---|---|---|
| BR-001/002 | One web application and domain; public service login and unadvertised platform login within that app | Browser routing and server-side realm separation |
| BR-003/004 | Mobile exclusively for patients; no public Super Admin registration | Reject administrative native access and privileged self-registration |
| BR-005 | Main admin self-registers, verifies email and awaits platform approval | Pending/rejected accounts cannot operate; atomic idempotent approval |
| BR-006/007/008 | One active subscription per independent system, monthly/yearly duration chosen by Super Admin; all local accounts share it | Concurrent approval/renewal and expiry checks |
| BR-009/010 | Main admin creates subadmins with equivalent operational permissions except account creation; employees have limited permissions | Deny direct/indirect account creation by subadmins; prevent privilege escalation |
| BR-011/012 | Platform admin sees administrative account details and subscription status across systems; expiry blocks administrative operations | Bounded platform directory; expiry checked server-side even during existing sessions |
| BR-013/014 | Independent lab, pharmacy and doctor systems; optional explicitly authorized linking | Cross-tenant denial and scoped relationship tests |
| BR-015/016 | Central append-only audit trail including platform actions | Deny mutation; authorized paginated reads; redact secrets and PHI |
| BR-017 | Pharmacy and doctor workflows deferred | No invented clinical rules |
| BR-018–024 | Geographic reference hierarchy and measured indexing for Iraqi governorates, districts and subdistricts | Referential integrity, query plans, tenant isolation, migration compatibility |
| BR-025–028 | Landing page lists services; no public platform login link or sitemap entry; privileged authentication separated server-side | Direct URL discovery must not bypass authorization; MFA and throttling |

## Architecture
Target apps/web consolidates website, portal-web and super-admin-web; preserve existing Arabic RTL landing assets and identity flows until verified replacement. Public service selection is a hint, never an authorization grant. Platform login uses an unadvertised route within the same web application, mandatory MFA, secure sessions, rate limiting and audit; noindex is not a security boundary. Reject platform identities on ordinary administrative login and vice versa. Do not expose a public platform enrollment flow. Existing /identity and recovery/invitation routes remain compatible until reviewed migration.
Target apps/mobile is patient-only. Retire Tauri and administrative native client scope after dependency review; preserve reusable PKCE core. Keep LI_NATIVE_API_ENABLED=false until patient identity, consent/relationship authorization, secure device adapters, live staging and independent review are complete. Current organization metadata pilot is not a patient API.
Use existing organizations as internal tenant identifiers, not a requirement that customers be institutions. Each independent system has one main admin ownership relationship and local memberships. Platform administrative metadata visibility does not imply clinical access. Subadmin account creation prohibition includes invitation and indirect escalation; other account-management permissions require explicit policy review before implementation.
Subscriptions have auditable history, one effective active entitlement per system, server-side time checks and transactional renewal; renewal must not reactivate independently suspended accounts. Calendar boundaries, timezone, legacy entitlement migration and patient access on expiry require reviewed policy. No payment integration implied.
Audit extends audit_events and Audit service; runtime insert-only boundary remains. Design separately authorized bounded read interface without broad runtime table grants or RLS bypass; log privileged reads/exports, failures, actor, target, tenant, correlation and redacted changes. Retention and export policy require review.
Geography: authoritative versioned reference data for Iraq including all currently recognized governorates (verify official source and codes before seeding), districts and subdistricts; stable identifiers and foreign keys with hierarchy consistency. Add nullable organization location references first, backfill verified data without guessing, then enforce approved constraints. Candidate B-tree (governorate_id,type,status) for platform directory and tenant-leading indexes for scoped queries; avoid redundant indexes and measure EXPLAIN (ANALYZE, BUFFERS) on representative synthetic distributions. No geographic authorization, no database-per-governorate or partitioning without evidence. Patient location only where justified by approved privacy requirements.

## Dependency-ordered delivery
1. Architecture documentation (this change).
2. Geographic database foundation: reference provenance, additive migrations, grants, constraints, indexes, query evidence.
3. Unified web shell and compatible session integration.
4. Main admin registration and verification.
5. Approval and subscription lifecycle.
6. Local account delegation and permission enforcement.
7. Central audit read boundary and event coverage (audit writes mandatory from first feature).
8. Super Admin dashboard.
9. Laboratory workflows under existing clinical release gates.
10. Patient-only mobile and identity integration.
11. Retire legacy clients after verified replacement.
12. Security, integration, performance and operational verification (also mandatory incrementally).
Each increment requires FEATURE_CHECKLIST.md, relevant security/quality contracts, threat model, negative and concurrency tests, CI, PROJECT_MAP update and independent review as applicable. Pharmacy/doctor workflow design remains deferred.

## Rollout and rollback
Documentation only; no schema, route, dependency, CI or production changes. Future changes use expand-migrate-contract, feature flags, compatible APIs and tested recovery. Do not remove legacy clients or data without reviewed rollback and required approval. No production readiness claim.
## Evidence
Existing baseline inspected: AGENTS.md, README.md, PROJECT_MAP.md, FEATURE_CHECKLIST.md, ADR 0002, repository tree, web routes, Provisioning and Audit services. Application/CI tests NOT RUN for this documentation change; independent review and hosting branch protection NOT VERIFIED. Before each implementation PR perform full applicable pre-change inspection under AGENTS.md.
