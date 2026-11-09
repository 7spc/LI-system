# LI-system — Implementation Blueprint V1.0

**Document ID:** ENG-BP-001  
**Date:** 2026-11-05  
**Status:** Proposed, build-oriented engineering baseline; requires architecture, clinical, security, privacy and operational approvals before production use.  
**Repository:** `7spc/LI-system`  
**Source of truth for progress:** `/PROJECT_MAP.md`  
**Normative requirements:** `docs/specifications/Healthcare_Platform_Master_Specification_V1.md`  
**Decision authority:** Accepted ADRs override proposals; unresolved conflicts block implementation of affected workflows.  
**Verified state at authoring:** Documentation exists; no Laravel/React application, migrations, APIs, tests, production deployment or clinical validation has been verified.

## S0 security foundation prerequisite (proposed)
Before tenant schema, identity implementation or clinical authorization, review `docs/security/SECURITY_FOUNDATION_S0.md`, `AUTHORIZATION_MATRIX.md`, `DATA_PROTECTION_STANDARD.md`, `SECURE_SDLC.md`, `INCIDENT_RESPONSE_PLAN.md`, `SECURITY_TEST_MATRIX.md`, and proposed ADR `docs/decisions/0002-tenant-isolation.md`. S0 decisions require accountable human approval. Low-risk M0 scaffolding can proceed while design decisions are resolved; affected features remain blocked. No S0 controls or tests are implemented merely by adding these documents.

## 0. How AI coding agents must use this blueprint

1. Read `PROJECT_MAP.md`, `AGENTS.md`, `FEATURE_CHECKLIST.md`, the relevant numbered master requirements, accepted ADRs and this blueprint **before** writing code.
2. Inspect the actual branch and filesystem. **Proposed paths below are not current files.** Never mark a module implemented merely because it appears in this document.
3. Select the smallest unblocked milestone. State requirement IDs, affected modules, authorization boundary, schema/API impact, tests and rollback before implementation.
4. Create schema and API contracts first, then application logic, UI, tests and documentation. Preserve module ownership and backward compatibility.
5. Verify with actual commands. Record PASS/FAIL/NOT RUN and evidence. Never fabricate benchmark results or security approvals.
6. Update `PROJECT_MAP.md` in the same PR/commit as changes, including paths, status, tests, blockers, next task and ADR links. If no map content should change, request explicit reviewer-approved exception; CI presently requires a map diff.
7. Clinical, legal, privacy, device-integration and operational release gates are human approvals; agents cannot self-approve.

**Status vocabulary:** `Proposed`, `Approved`, `In progress`, `Implemented—unverified`, `Verified`, `Blocked`, `Released`. “Verified” means tests and review evidence exist; “Released” additionally requires clinical/security/operational sign-off.

## 1. Scope, constraints and delivery boundaries

**Initial target:** multi-tenant laboratory information system for independent labs and branches, supporting identity/tenancy, patient registry, test catalog, orders, specimen custody, results, authorized review, report generation, audit, queues and operational tooling. Expansion to clinics, pharmacy, e-prescriptions and cross-organization record exchange is explicitly **out of initial implementation scope** unless separately approved.

**Proposed stack:** Laravel/PHP, MySQL InnoDB, Redis queues/cache, private object storage, React + TypeScript + Vite + Bootstrap; Tauri desktop adapter and Capacitor mobile client only when workflows and device constraints are approved. Start as a modular monolith; no Kafka, service mesh, multi-region active-active clinical writes or Go/Rust microservices by default. See proposed `docs/decisions/0001-modular-monolith-first.md` (not accepted unless owner approves).

**Non-negotiable invariants:**
- No cross-tenant or cross-branch access without explicit, audited policy grants. Client-supplied tenant IDs are never sufficient authorization.
- Clinical state changes occur in authoritative database transactions with concurrency control; event projections never authorize clinical releases.
- Released results are not overwritten. Corrections create auditable amendments and preserve prior versions.
- Every clinically material action records authenticated actor, tenant/branch, timestamp, previous/new state, reason and correlation ID as appropriate.
- No PHI, credentials, session tokens or sensitive report payloads in URLs, generic logs, metrics labels, QR public verification or outbound notifications.
- Retries of external or client actions cannot create duplicate orders, charges, specimen IDs, approvals or notification side effects.
- Unapproved analyzer messages, QC failures, wrong units or ambiguous patient identity are quarantined, not silently accepted.

## 2. Repository layout — proposed, not yet created

```text
LI-system/
├── AGENTS.md
├── FEATURE_CHECKLIST.md
├── PROJECT_MAP.md                 # living progress ledger; update every change
├── IMPLEMENTATION_BLUEPRINT.md    # this document
├── README.md
├── .github/
│   ├── workflows/                 # map, backend, frontend, security, contract checks
│   ├── CODEOWNERS
│   └── pull_request_template.md
├── apps/
│   ├── api/                       # Laravel application; PHP dependencies/migrations
│   │   ├── app/
│   │   │   ├── Modules/
│   │   │   │   ├── Identity/
│   │   │   │   ├── Tenancy/
│   │   │   │   ├── Patients/
│   │   │   │   ├── Catalog/
│   │   │   │   ├── Orders/
│   │   │   │   ├── Specimens/
│   │   │   │   ├── Devices/
│   │   │   │   ├── Results/
│   │   │   │   ├── Reports/
│   │   │   │   ├── Notifications/
│   │   │   │   ├── Billing/
│   │   │   │   ├── Inventory/
│   │   │   │   └── Audit/
│   │   │   └── Shared/            # narrow infrastructure and contracts only
│   │   ├── database/migrations/
│   │   ├── routes/api.php
│   │   ├── tests/Unit/
│   │   ├── tests/Feature/
│   │   └── tests/Integration/
│   ├── web/                       # React + TS + Vite + Bootstrap
│   │   ├── src/app/
│   │   ├── src/features/
│   │   ├── src/shared/
│   │   └── tests/
│   ├── desktop/                   # deferred: Tauri device integration
│   └── mobile/                    # deferred: Capacitor patient application
├── packages/
│   ├── api-contracts/             # OpenAPI schemas and generated types (when approved)
│   └── ui-tokens/                 # shared accessible design tokens
├── infrastructure/
│   ├── local/                     # local dev only; synthetic data
│   ├── ci/
│   └── deploy/                    # environment manifests after approval
└── docs/
    ├── architecture/
    ├── decisions/
    ├── planning/
    ├── specifications/
    ├── security/
    ├── testing/
    ├── operations/
    ├── policies/
    └── legal/
```

**Boundary enforcement:** Controllers are thin; module application services own workflows; domain invariants are tested; repositories/data access are scoped; events are versioned. No module directly mutates another module's tables. Shared package cannot import domain modules. Add dependency-boundary checks when code exists. Avoid premature abstractions and circular imports.

## 3. Module ownership and dependencies

| Module | Owns | Depends on | First milestone |
|---|---|---|---|
| Identity | credentials, MFA, sessions, user lifecycle | Audit | M1 |
| Tenancy | tenants, branches, memberships, active context, policies | Identity, Audit | M1 |
| Audit | append-only security/clinical events | tenant/actor context | M1 |
| Patients | patient demographics, identifiers, deduplication cases | Tenancy, Audit | M2 |
| Catalog | test/panel definitions, units, approved reference intervals, versions | Tenancy, Audit | M2 |
| Orders | order aggregate, order items, idempotency | Patients, Catalog, Tenancy, Audit | M3 |
| Specimens | barcodes, custody transitions, label reprints | Orders, Tenancy, Audit | M3 |
| Devices | adapters, raw messages, mapping, QC quarantine | Specimens, Catalog, Audit | M5 |
| Results | observations, validation, review, approval, amendments | Orders, Specimens, Catalog, Audit | M4 |
| Reports | immutable report versions, private files, QR verification | Results, Audit | M4 |
| Notifications | outbox dispatch, delivery attempts, escalation | versioned events, Audit | M5 |
| Billing | invoices, payments, reconciliation | Orders, Audit | M5 |
| Inventory | lots, stock movements, expiry | Catalog, Audit | M5 |

Cross-module dependency is an application-service/API or versioned event, never direct foreign-domain mutation. For consistency-sensitive operations use one local DB transaction through an orchestrating application service; identify aggregate ownership and audit requirements in design review.

## 4. Database implementation blueprint

### 4.1 Shared rules
- MySQL InnoDB with explicit migrations, foreign keys, unique constraints, indexes, UTF-8, UTC instants, immutable IDs and a documented key-generation strategy. Select supported MySQL and Laravel versions at scaffolding time; pin them in lockfiles.
- `tenant_id` on every tenant-owned table; `branch_id` where branch-specific. Enforce tenancy in query scopes **and** application policies; test deliberate bypass attempts. Global `users` do not imply global patient access.
- Use opaque identifiers externally; never rely on unguessable IDs instead of authorization. Choose UUID/ULID and storage representation by ADR before first migration.
- Unique keys involving tenant and branch must include appropriate scope; use transactional locks and version columns for concurrent state transitions.
- Keep immutable history for clinical records, custody and audit; deletion/retention are separate controlled workflows.
- Sensitive demographics and identifiers require data classification, encryption strategy, retention, consent/access controls and backups. Avoid direct identifiers in event payloads.

### 4.2 Candidate tables and constraints (design, not executable migrations)

| Table | Minimum conceptual columns | Required constraints / indexes |
|---|---|---|
| `tenants` | id, name, status, timestamps | unique tenant ID; status enum/check strategy |
| `branches` | id, tenant_id, name, status | FK tenant; index `(tenant_id,status)` |
| `users` | id, login identity, password hash, MFA state | unique normalized login where applicable |
| `memberships` | id, user_id, tenant_id, branch_id nullable, role, status | unique membership scope; FK user/tenant/branch; active lookup index |
| `patients` | id, tenant_id, branch_id nullable, demographics, version | `(tenant_id,id)` lookup; controlled duplicate workflow |
| `patient_identifiers` | id, tenant_id, patient_id, type, encrypted_value, lookup_digest | unique verified identifier per scoped type where lawful; never raw index of PHI |
| `catalog_test_versions` | id, tenant_id, code, version, effective dates, units, specimen type | unique `(tenant_id,code,version)`; approved immutable versions |
| `reference_range_versions` | id, tenant_id, test_version_id, applicability, effective dates | index test/version and validity; clinical approval provenance |
| `orders` | id, tenant_id, branch_id, patient_id, state, version, ordered_at | scoped patient FK design; `(tenant_id,branch_id,state,ordered_at)` |
| `order_items` | id, tenant_id, order_id, test_version_id, status | FK order/catalog version; unique line identity |
| `idempotency_records` | tenant_id, actor_scope, operation, key_hash, request_hash, response_ref, expiry | unique `(tenant_id,actor_scope,operation,key_hash)`; conflict on changed request |
| `specimens` | id, tenant_id, branch_id, order_id, barcode, state, version | unique non-reused barcode within defined global/scope policy; order index |
| `custody_events` | id, tenant_id, specimen_id, actor_id, event_type, location, occurred_at, reason | append-only; `(tenant_id,specimen_id,occurred_at)` |
| `observations` | id, tenant_id, order_item_id, source, original_value, unit, QC flags | source/provenance retained; order item index |
| `result_versions` | id, tenant_id, order_item_id, version, state, value, unit, source_obs_id | unique `(tenant_id,order_item_id,version)`; no in-place released overwrite |
| `result_approvals` | id, tenant_id, result_version_id, actor_id, stage, decision, timestamp | unique approval stage policy; audit linkage |
| `report_versions` | id, tenant_id, order_id, version, storage_key, digest, status | unique `(tenant_id,order_id,version)`; private object access |
| `outbox_events` | id, tenant_id, aggregate_type, aggregate_id, version, schema_version, payload, status, created_at | publisher scan index; unique event ID |
| `processed_events` | consumer_name, event_id, tenant_id, processed_at | unique `(consumer_name,event_id)` in durable DB |
| `audit_events` | id, tenant_id, actor_id, action, subject_type, subject_id, time, correlation_id, metadata | append-only, restricted access, tamper-evidence design |

**Important:** Cross-table tenant integrity cannot be assumed from separate FKs alone. Before implementing, decide composite tenant-scoped FKs vs service-layer checks plus database constraints, and test deliberately mismatched tenant references. Field types, nullability, encryption and indexes require migration-by-migration review. Billing, devices, inventory and notifications have additional tables in later milestones.

### 4.3 Migration order
1. Users, tenants, branches, memberships, permissions, sessions, audit.
2. Patient registry and verified identifiers.
3. Catalog versions and reference intervals.
4. Orders, order items, idempotency records.
5. Specimens, custody events and label audit.
6. Observations, result versions, approvals and critical alerts.
7. Report versions and private storage metadata.
8. Outbox, processed events, delivery attempts; device/QC, billing and inventory later.

For each migration: write constraints and indexes, test forward migration on empty and populated synthetic datasets, define backup and restore, avoid irreversible destructive changes, and apply expand–migrate–contract for live schema changes.

## 5. API contract blueprint (proposed, not finalized)

**Base:** `/api/v1`; HTTPS; JSON; OpenAPI 3.1 source stored in `packages/api-contracts/openapi.yaml` once approved. Use secure same-site cookie sessions for first-party web where deployment permits; document CSRF, CORS and mobile token strategy separately. Never assume one credential scheme fits all clients.

### 5.1 Request and response conventions
- Request IDs and trace IDs; versioned validation errors with stable machine-readable codes; 401 unauthenticated, 403 unauthorized, 404 for inaccessible resource when non-disclosure policy requires, 409 state/version/idempotency conflict, 422 invalid input, 429 rate limit.
- Server resolves active membership/tenant/branch from authenticated context; client-supplied context is only a request to switch, validated against membership.
- Cursor pagination with scoped deterministic sort; bounded page sizes; no unrestricted exports.
- Mutating retryable operations use `Idempotency-Key` and request digest; conflicting reuse returns 409.
- State-changing clinical operations use expected aggregate version / `If-Match` semantics and transactionally reject stale writes.

### 5.2 Initial endpoint inventory

| Method | Proposed route | Authorization | Milestone |
|---|---|---|---|
| POST | `/auth/login` | public with rate limit and MFA challenge | M1 |
| POST | `/auth/logout` | authenticated | M1 |
| GET | `/me` | authenticated | M1 |
| POST | `/contexts/activate` | verified membership | M1 |
| GET | `/patients` | tenant-scoped patient search permission | M2 |
| POST | `/patients` | patient create permission | M2 |
| GET | `/patients/{id}` | tenant + patient relationship | M2 |
| GET | `/catalog/tests` | active tenant catalog read | M2 |
| POST | `/orders` | order-create permission + idempotency | M3 |
| GET | `/orders/{id}` | scoped order access | M3 |
| POST | `/orders/{id}/confirm` | order transition + version check | M3 |
| POST | `/specimens/{id}/collect` | collector role + two identifiers | M3 |
| POST | `/specimens/{id}/receive` | custody permission + version check | M3 |
| POST | `/results/{id}/validate` | authorized technical reviewer | M4 |
| POST | `/results/{id}/approve` | authorized approver + separation of duties | M4 |
| POST | `/results/{id}/amend` | amendment authority + reason | M4 |
| GET | `/reports/{id}/download` | scoped private access; no public PHI | M4 |
| GET | `/verification/{opaque_token}` | public minimal authenticity metadata only | M4 |

All paths and exact payload fields are **proposals** until OpenAPI contract approval; do not code endpoints from this table alone. Require explicit request/response examples, negative tests and security review for each endpoint.

### 5.3 Example contract: order creation (illustrative, not approved)

```json
{
  "patient_id": "opaque-patient-id",
  "branch_id": "requested-branch-id",
  "items": [{"test_version_id": "approved-catalog-version"}],
  "priority": "routine"
}
```

Server validates branch membership, patient relationship, active catalog version, billing policy, input bounds and idempotency. Returns an opaque order ID and current version; no patient demographics echoed unnecessarily. Tests cover duplicate keys, changed-body reuse, concurrent creation, wrong tenant, revoked membership and stale catalog version.

## 6. Clinical state machines and invariants

**Exact state definitions must be signed off by a laboratory medical director before clinical production.** Draft flows:

- **Order:** `draft → confirmed → collected/processing → review → released`; `cancelled` allowed only from specified states with reason; amendments are versioned after release. Partial order-item completion must not falsely release unfinished items.
- **Specimen:** `registered → collected → received → in_process → stored/disposed`, with explicit `rejected` and documented transfer events. A reprint does not generate a new specimen identity.
- **Observation/result:** `received_or_entered → quarantined_or_validated → technical_review → clinical_approval → released`; post-release correction creates a **new** version with linked original, reason and authorized reviewer.
- **Critical value:** `detected → notification_pending → notified → acknowledged` with timeout escalation, fallback channel, human confirmation and immutable audit.

**Transition transaction template:** authorize actor and tenant; lock/read current aggregate version; validate patient/specimen/QC/reference rules; reject illegal transition; persist state/version and audit; write outbox event in same transaction; commit; dispatch side effects asynchronously. Return stable conflict codes. Test concurrent requests, process crash, repeated message, lost queue and mismatched tenant.

**Offline:** clinical downtime paper fallback is documented, reconciled and independently checked. Do not implement offline clinical approvals or blind last-write-wins sync without an approved conflict/safety protocol.

## 7. Authentication, authorization and security build plan

1. Authenticated user identity independent of tenant membership. Secure password hashing, email/phone verification if approved, MFA for privileged roles, secure session rotation/revocation, CSRF for cookie-authenticated state changes, brute-force protection, secure reset flows.
2. Tenant and branch context is explicit server-side. Membership can be revoked and is rechecked at each sensitive action. Support accounts may require separate time-limited, approved and audited elevation.
3. Policies combine RBAC with resource relationships, purpose of use, branch scope, patient linkage, state, separation of duties and emergency-access rules. Default deny.
4. Every repository query, worker job, event, cache key, report storage access and export is tenant scoped; test cross-tenant and cross-branch isolation with fixtures.
5. Secrets via environment/secret manager, never in git. Private encrypted storage and transport; logs/telemetry redacted. Signed URLs must be short-lived and still respect authorization requirements.
6. CI gates: dependency audits, secret scanning, PHP static analysis, type checks, formatting, unit/integration tests, tenant/IDOR/mass-assignment tests, OpenAPI contract tests and map integrity. Branch protection and required checks need repository administrator configuration.
7. Threat model and privacy impact assessment updated per milestone. Security testing is necessary but never proof of complete vulnerability elimination.

## 8. Reliable asynchronous processing

- Transactional outbox row and authoritative business state commit atomically. Publisher retries safely; consumers assume at-least-once delivery, use durable processed-event records and are idempotent.
- Event envelope: `event_id`, `event_type`, `schema_version`, `tenant_id`, `aggregate_id`, `aggregate_version`, `occurred_at`, `correlation_id`, minimal redacted payload.
- Bounded retries with exponential backoff/jitter, dead-letter quarantine, authorized redrive, ordering checks per aggregate, observability for lag and failure. No assertion of exactly-once delivery or zero data loss.
- Separate worker pools and queue budgets for critical escalation, analyzer ingestion, report generation, notifications and bulk exports. Do not allow a PDF surge to starve critical workflows.
- Redis is not authoritative for irreversible clinical deduplication; durable MySQL uniqueness/transaction controls remain mandatory.

## 9. Frontend and accessibility blueprint

- React feature folders mirror backend domains. Typed API client generated from approved OpenAPI; no ad hoc client schemas.
- Layout shell supports Arabic RTL and English LTR, keyboard navigation, visible focus, accessible labels, high contrast, responsive desktop/tablet/mobile views and no horizontal overflow.
- Explicit loading, validation, conflict, unauthorized, offline and retry states. Clinical result and patient identifiers remain visible enough to prevent selection errors while minimizing unnecessary PHI exposure.
- Role-aware UI improves usability but never substitutes server authorization. Require confirmation and reason entry for irreversible or clinical state transitions.
- Print design: A4 bilingual report, traceable version/amendment indicators, barcode/QR verification with no public PHI. Thermal label templates must be device-tested, not guessed.
- UI tests: keyboard, screen-reader semantics, RTL layout, mobile breakpoints, stale data, tenant switch, session expiry and concurrent conflict handling.

## 10. Infrastructure, observability and resilience

**Local development:** reproducible PHP/Node/MySQL/Redis setup, synthetic fixtures, pinned dependencies, migration and test commands, isolated local storage. No patient production data.

**Staging:** representative synthetic datasets, secret management, isolated tenancy tests, backup/restore drills, instrument simulator, load tests and alert validation. Production topology/data residency require approval.

**Observability:** OpenTelemetry-compatible correlation IDs; PHI-safe structured logs; latency p50/p95/p99, errors, DB saturation/locks, queue depth/age, outbox backlog, analyzer failures, critical escalation age, report generation, authorization denials and per-tenant fairness without sensitive labels.

**Resilience:** timeouts, bounded retries, circuit breakers for external integrations, backpressure, cache failure fallback, rate limiting, health/readiness checks, encrypted backup and measured restore. Provisional SLO/RTO/RPO values are targets, not achieved performance.

**Scaling gates:** profile before adding replicas, read models, sharding, Kafka or microservices. Authoritative clinical writes cannot use stale projections. Multi-region active-active clinical writes are deferred pending an approved safety and conflict model.

## 11. Dependency-ordered implementation milestones

| Milestone | Deliverable | Prerequisites | Exit evidence | Current status |
|---|---|---|---|---|
| M0 | Approve blueprint/ADRs, select runtime versions, scaffold dev environment and CI | Owners assigned | Review sign-offs, reproducible setup, CI evidence | Proposed |
| M1 | Identity, tenant/branch membership, policies, audit, session/MFA foundation | M0, threat model | Cross-tenant/IDOR/session/MFA negative tests, migration tests | Not started |
| M2 | Patient registry, verified identifiers, catalog/versioned reference ranges | M1, clinical identity/catalog approval | Dedup and catalog-version tests; clinical sign-off | Not started |
| M3 | Order creation/idempotency, specimen identity/custody, label flow | M2 | State transition, concurrency, barcode and custody tests | Not started |
| M4 | Observation provenance, validation, QC gating, review, approval, amendments, reports | M3, clinical policies | Clinical safety tests, PDF verification and audit tests | Not started |
| M5 | Analyzer adapters, critical escalation, notifications, billing/inventory as prioritized | M4, device/vendor and workflow approval | Simulator, quarantine, queue replay and escalation tests | Not started |
| M6 | Patient/clinician access, desktop/mobile as separately approved | M4–M5, consent design | Access and accessibility tests | Not started |
| M7 | Hardening, scale tests, backup restore, staged rollout | all launch-critical milestones | Measured SLOs, security review, clinical/legal/ops sign-offs | Not started |

**Do not confuse milestones with release scope:** P0 clinical safety requirements in the master specification may require implementation earlier than the table suggests. Resolve ordering with the clinical owner and record the decision. Each milestone should be broken into reviewable PR-sized tasks with acceptance criteria.

### M0 first executable task package
1. Record decisions on supported Laravel/PHP/Node/MySQL/Redis versions, ID strategy, tenant FK enforcement, authentication session strategy, module boundaries and deployment jurisdiction.
2. Create `apps/api` using an officially supported Laravel release; create `apps/web` with React/TS/Vite/Bootstrap. Lock dependencies and document reproducible install commands.
3. Configure local MySQL/Redis with synthetic data; add health checks, formatting, static analysis, unit test runners and basic CI.
4. Create OpenAPI skeleton and one harmless `/health` endpoint (must not disclose secrets or infrastructure internals); test response, errors and deployment health.
5. Add dependency-boundary checks, safe config loading, security headers and baseline audit/log redaction.
6. Run all available checks, document actual outcomes and limitations; update `PROJECT_MAP.md` with exact paths and evidence.

**M0 acceptance:** clean clone + documented setup succeeds in supported environment; backend/frontend start; health endpoint tests pass; CI jobs execute; no secrets committed; dependency lockfiles exist; `PROJECT_MAP.md` matches files. **Not equivalent to clinical readiness.**

### M1 first vertical slice after M0
Provision tenant and branch with audited admin workflow → create staff user → assign membership/role → login with approved MFA policy → activate tenant context → access tenant-scoped protected endpoint → revoke membership/session → verify access denied. Include second tenant and deliberate cross-tenant requests in every integration test.

## 12. Test matrix and evidence contract

| Area | Mandatory scenarios | Evidence |
|---|---|---|
| Identity/tenant | missing membership, revoked role, cross-tenant IDOR, branch switch, MFA bypass | feature/integration tests + reviewer |
| Data integrity | concurrent writes, FK tenant mismatch, duplicate IDs, failed transaction | DB integration tests |
| Orders/specimens | repeated idempotency key, invalid state, wrong patient, label reprint, custody gaps | workflow tests + clinical review |
| Results/reports | invalid QC/units, unauthorized approval, duplicate release, amendment, PHI-safe QR | safety tests + signed review |
| Queues/events | publisher crash, duplicate/reordered delivery, poison message, replay, lag | fault-injection evidence |
| UI | Arabic RTL, English LTR, keyboard, responsive, conflict/error states | browser/accessibility tests |
| Security | injection, mass assignment, SSRF, report leakage, rate limit, session revocation | automated scans + manual review |
| Operations | load/stress/soak, backup restoration, alerting, rollback | raw metrics and drill logs |

Every PR reports: commands, exact exit status, test count, environment, relevant artifact links, what was not run, known residual risks and reviewer approval. Use synthetic data only unless explicit governance permits otherwise.

## 13. Release gates and blockers

**Blocking approvals:** Iraqi privacy/health regulations, data residency, patient verification and cross-tenant sharing, critical-value thresholds/escalation, lab test/reference-range validation, supported analyzers/printers, report signature requirements, downtime reconciliation, data retention, finance/tax obligations, disaster recovery targets and clinical governance.

**Technical release gates:** secure configuration and secret rotation; all P0 requirements mapped to passing tests; approved migrations/rollback; load results meeting approved SLOs; restoration drills; incident response; independent security review; accessibility/RTL validation; monitoring and on-call ownership; final clinical/legal/operations sign-off. No agent may claim these gates passed without recorded evidence.

## 14. Decision register and change control

| Decision | Proposed baseline | Approval status |
|---|---|---|
| Application architecture | Laravel modular monolith | ADR 0001 proposed |
| Database | MySQL InnoDB, scoped transactions | Needs engineering review |
| Queue/event reliability | Redis workers + transactional outbox | Needs engineering review |
| Client framework | React/TypeScript/Vite/Bootstrap | Needs engineering review |
| Identity/tenancy FK strategy | Composite scoped constraints + policies where feasible | Open |
| IDs and external representations | Opaque UUID/ULID after ADR | Open |
| Auth session/mobile tokens | First-party secure sessions; mobile strategy separate | Open |
| Clinical thresholds and sign-offs | Facility-approved | Blocked pending clinical owners |
| Data residency and retention | Jurisdictional review required | Blocked pending legal/privacy |
| Analyzer and printer support | Explicit vendor/model matrix | Blocked pending device inventory |
| Scale-out services/Kafka | Defer until measured need | Proposed |

Changes to this blueprint require: rationale, affected requirement IDs, updated ADR if architectural, migration/API compatibility review, updated tests, `PROJECT_MAP.md` update and owner review. Maintain a single authoritative blueprint; module-specific specifications may refine but not silently contradict it.

## 15. Agent handoff template

```text
Branch / commit:
Milestone and requirement IDs:
Current actual paths:
Implemented changes:
Database/API changes and compatibility:
Security/tenant/clinical risks:
Exact verification commands and outcomes:
Not-run checks / blockers:
PROJECT_MAP.md changes:
Next smallest unblocked task:
Owner decisions required:
```

---

**End of Implementation Blueprint V1.0.** This is a build plan, not proof of implementation, regulatory compliance, capacity, or clinical safety.

## Performance and frontend request orchestration (M0 onward)
Implement the reviewed specification in `docs/architecture/PERFORMANCE_AND_REQUEST_MANAGEMENT.md`: measured tenant-scoped SQL indexes and query budgets; cursor pagination; React route lazy loading, skeleton/error/stale states and large-list virtualization; proposed TanStack Query for concurrent independent reads, deduplication, debounced/cancelled search, scoped cache invalidation, bounded retries and request backpressure. Clinical writes must remain transactional, version-checked and idempotent. Acceptance tests PERF-REQ-01..07, PERF-DB-01..02, PERF-UI-01..02 and PERF-LOAD-01 are mandatory when the relevant modules exist. Current application status: NOT RUN.


## Performance, security and reliability hardening V2
`docs/architecture/PERFORMANCE_SECURITY_HARDENING_V2.md` is the proposed hardening contract: P0 tenant/clinical authorization, MFA/revocation, transaction safety, PHI protection, audit and restore; P1 measured indexing, request orchestration, frontend performance, worker isolation and observability; P2 evidence-triggered replicas, partitioning and analytics. Implement HARD-SEC-01..05, HARD-REL-01, HARD-PERF-01..02, HARD-UI-01, HARD-REQ-01, HARD-OPS-01..02 and HARD-SCALE-01 when applicable. Proposed SLOs are not achieved measurements; application tests NOT RUN.

## Platform administration provisioning decision (proposed; not implemented)
Use a global identity with independent organization memberships. Platform Super Admin creates standalone laboratories or multi-module organizations and invites their first Organization Admin; tenant administrators cannot create organizations or platform roles. Standalone labs enable only LIS modules; pharmacy/clinic remain deferred. Refer to [Platform Administration and Organization Provisioning](docs/architecture/PLATFORM_ADMINISTRATION_AND_PROVISIONING.md) and its approval gates and negative tests before IAM migrations or endpoints.

### Canonical IAM V2 design contract
Before writing identity/tenant migrations, use [IAM Foundation V2](docs/architecture/IAM_FOUNDATION_V2.md) as the canonical logical model: `users -> organization_memberships -> role_assignments -> roles -> role_permissions -> permissions`, with explicit branch/module scope. The earlier `memberships.role` table is a simplified illustrative inventory, **not** an approved implementation schema. All IAM contracts remain proposed pending S0/ADR approvals.
