# LI-system — Living Project Map

> **Canonical location:** `/PROJECT_MAP.md` (repository root)  
> **Purpose:** A continuously maintained, evidence-based navigation and progress ledger for human developers and AI coding agents.  
> **Version:** 1.0  
> **Last verified:** 2026-11-05
> **Verified against:** GitHub `7spc/LI-system`, branch `engineering/quality-gates-v1` (pending merge; verify main after merge)
> **State:** Planning/documentation only. No application implementation or tests have been verified.  
> **Owner:** Repository maintainers; every contributing agent must keep this document current.

## 0. Mandatory agent operating protocol

**Read this map first** at the start of every task, then read `AGENTS.md`, `FEATURE_CHECKLIST.md`, and the relevant requirements. Treat this document as an index, **not** as proof that a feature works. Confirm the real files, git status, code, tests, and environment before modifying anything.

**Update this map in the same commit/PR as every meaningful change**: a new or removed file/directory, module, API, database migration, feature status, bug fix, dependency, architectural decision, test, deployment configuration, or milestone. Do not defer updates until the end of a sprint. Even if only tests or documentation change, record the relevant evidence. If no map field changes, explicitly note `PROJECT_MAP.md reviewed — no changes required` in the commit/PR description.

**Never invent progress.** `Done` requires implemented code, passing applicable automated tests, and review/acceptance evidence. `Production-ready` additionally requires security, clinical, operational, and deployment release gates. If evidence is missing, use `Unverified`, `Blocked`, or `In progress`.

**Never write secrets, credentials, access tokens, patient identifiers, clinical data, or private operational URLs in this file.** Record configuration variable **names**, not values. This file is suitable for repository history.

### Task-start checklist

1. Read this file, `AGENTS.md`, `FEATURE_CHECKLIST.md`, and the applicable specification section.
2. Inspect the actual repository tree, current branch, changed files, migrations, and relevant tests; correct stale map entries before relying on them.
3. Identify impacted modules, interfaces, tenant boundaries, permissions, clinical safety concerns, and existing test coverage.
4. Choose a small, reviewable scope and define acceptance criteria before implementation.
5. Record any mismatch between this map and the repository in the task/PR.

### Task-finish checklist — required before claiming completion

1. Update affected feature status and link to concrete file paths, tests, and review evidence.
2. Update the directory map, module registry, API/data registry, migrations, decisions, dependencies, and open risks **where changed**.
3. Add a concise entry to the progress log with date, scope, evidence, and next action.
4. Run relevant checks and report **actual** results, including failures or skipped checks; never imply CI passed if not run.
5. Verify that new file paths exist, internal Markdown links resolve, no sensitive data is present, and status labels match evidence.
6. Commit the map with the corresponding changes; keep `main` untouched until the changes are explicitly merged.

## 1. Project identity and source of truth

| Field | Current value |
|---|---|
| Project | LI-system / Healthcare Integrated System |
| Repository | `7spc/LI-system` (private) |
| Default branch | `main` |
| Documentation work branch | `docs/healthcare-foundation-v1` |
| Product model | Proposed multi-tenant SaaS for independent laboratories, each with branches |
| First release | Laboratory Information System (LIS), with platform foundation and core operations |
| Future domains | Clinic, pharmacy, prescriptions, broader patient services |
| Primary language requirements | Arabic and English; RTL/LTR support |
| Requirements authority | `docs/specifications/Healthcare_Platform_Master_Specification_V1.md` (draft, pending stakeholder approval) |
| Engineering rules | `AGENTS.md` and `FEATURE_CHECKLIST.md` |
| Legal authority | **None approved yet**; terms/policies are drafts requiring professional review |
| Deployment environment | Not established |
| Current overall status | **Planning / documentation — implementation not started** |

**Source precedence:** Applicable law and approved clinical safety procedures > approved requirements and security controls > versioned architectural decisions > current code/API/database contracts > this map's descriptive summaries. Escalate conflicts; do not silently override higher-authority rules.

## 2. Current repository map (verified on documentation branch)

```text
LI-system/
├── README.md                                  # Minimal repository README
├── AGENTS.md                                  # AI Engineering Constitution V4
├── FEATURE_CHECKLIST.md                      # Mandatory change checklist
├── PROJECT_MAP.md                            # This living project map (added by this change)
└── docs/
    ├── specifications/
    │   └── Healthcare_Platform_Master_Specification_V1.md
    ├── planning/
    │   └── Healthcare_Platform_Implementation_Plan.md
    ├── policies/
    │   └── Healthcare_Platform_Policies.md
    └── legal/
        └── Healthcare_Platform_Terms_of_Use.md
```

**Important:** This is the branch layout, not necessarily the layout of `main`. As of the last verification, `main` had only `README.md`. The branch has not been merged. PDFs and the additional files inside the V4 governance ZIP are **not yet present** in the repository; do not claim otherwise.

### Proposed application layout — NOT YET CREATED

```text
apps/
  web/             # React + TypeScript + Vite + Bootstrap
  desktop/         # Tauri staff desktop application
  mobile/          # Capacitor patient application
backend/           # Laravel modular monolith / API
packages/          # Shared typed contracts and UI utilities, if needed
infra/             # Deployment and infrastructure as code
scripts/           # Validation and maintenance automation
tests/             # Cross-module/end-to-end/security tests
docs/
  architecture/    # ADRs, interfaces, data model, diagrams
  operations/      # Runbooks, backup/restore, incident response
  validation/      # Clinical validation and release evidence
```

The proposed tree is **not an instruction to create empty folders**. Update it to match actual decisions and files as implementation begins. Avoid duplicate sources of truth.

## 3. Architecture map

| Layer | Planned technology | Status | Notes |
|---|---|---|---|
| Web UI | React, TypeScript, Vite, Bootstrap | Planned | Accessible, responsive, bilingual |
| Staff desktop | Tauri | Planned | Printer, barcode, analyzer access subject to validation |
| Patient mobile | Capacitor | Planned | Android/iOS release process not established |
| Backend API | Laravel / PHP | Planned | Modular monolith, strict authorization |
| Relational database | MySQL | Planned | Tenant isolation and clinical integrity controls |
| Cache/queues | Redis | Planned | Not the sole source of durable clinical events |
| File storage | Encrypted object storage | Planned | Reports, attachments, access controls |
| Reliable events | Database transactional outbox | Planned | Retries, idempotency, reconciliation |
| Monitoring | Logs, metrics, traces, alerting | Planned | Privacy-safe telemetry |
| CI/CD | Automated quality/security/release gates | Planned | No successful pipeline evidenced |

**Non-negotiable boundaries:** Tenant isolation for every data path; patient access based on authorization and relationship, not just user role; no unreviewed automatic clinical result release; immutable audit history for clinically significant events; no sensitive information in logs, notifications, or analytics.

## 4. Module ownership and implementation registry

Status vocabulary: `Not started`, `Planned`, `In progress`, `Blocked`, `Implemented — unverified`, `Verified`, `Released`, `Deferred`. Use `Verified` only with concrete passing evidence.

| ID | Module | Scope | Planned code owner/path | Status | Evidence / next action |
|---|---|---|---|---|---|
| MOD-001 | Identity & access | Auth, MFA, RBAC, sessions, break-glass | `backend/` + apps | Not started | Design authorization model |
| MOD-002 | Tenancy & branches | Organization isolation, staff/branch settings | `backend/` | Not started | Define tenant boundaries |
| MOD-003 | Patient identity | Registration, duplicate detection, reconciliation | `backend/` | Not started | Define identifiers and merge controls |
| MOD-004 | Test catalog | Tests, panels, units, reference intervals | `backend/` | Not started | Clinical review required |
| MOD-005 | Orders & specimens | Orders, collection, barcodes, custody, rejection | `backend/` | Not started | Define state machine |
| MOD-006 | Results & approval | Entry, validation, sign-off, amendments | `backend/` | Not started | Clinical safety approval required |
| MOD-007 | QC & analyzers | QC, calibration, integration, result quarantine | `backend/` + desktop | Not started | Hardware/protocol matrix required |
| MOD-008 | Critical result alerts | Escalation, acknowledgement, audit | `backend/` | Not started | Define clinical thresholds and escalation |
| MOD-009 | Reporting & documents | PDF reports, revisions, controlled access | `backend/` + apps | Not started | Define bilingual report templates |
| MOD-010 | Patient portal | History, sharing, report access | `apps/web/` / `apps/mobile/` | Not started | Consent and identity controls |
| MOD-011 | Billing & cashiers | Pricing, invoices, refunds, reconciliation | `backend/` + web | Not started | Define financial audit controls |
| MOD-012 | Inventory & equipment | Reagents, lots, expiry, maintenance | `backend/` + web | Not started | Define traceability |
| MOD-013 | Notifications | SMS/email/push, preferences, privacy | `backend/` | Not started | Delivery and escalation separation |
| MOD-014 | Analytics & dashboards | Operational, financial, quality KPIs | `backend/` + web | Not started | Tenant-safe aggregates |
| MOD-015 | Platform operations | Deploy, backup, monitoring, recovery | `infra/` | Not started | Set RPO/RTO and restore drills |
| MOD-016 | Future clinic/pharmacy | Clinics, dispensing, prescriptions | TBD | Deferred | Preserve extension contracts only |

**Registry maintenance:** When a module is implemented, replace its planned path with its **real entry points**, domain owner, dependent modules, tables, API contract, relevant tests, and exact evidence link. Add a module-specific `README.md` when complexity warrants it. No status may be promoted on the basis of generated code alone.

## 5. Milestone and progress tracker

| Milestone | Exit criteria | Status | Evidence |
|---|---|---|---|
| M0 — Requirements baseline | Documents drafted and stakeholder gaps recorded | In progress | Master spec and planning docs on work branch |
| M1 — Engineering foundation | Reproducible setup, auth, tenancy, CI, tests | Not started | None |
| M2 — LIS workflow | Patient → order → specimen → result → approval → report | Not started | None |
| M3 — Safety & device integration | QC, critical values, validated analyzer/printer workflows | Not started | None |
| M4 — Business operations | Billing, cashier, inventory, dashboards | Not started | None |
| M5 — Cross-platform clients | Desktop and mobile packaging and compatibility | Not started | None |
| M6 — Production validation | Clinical UAT, security, load, backup restore, compliance review | Not started | None |
| M7 — Controlled release | Signed builds, runbooks, monitoring, approval records | Not started | None |

Do **not** calculate a fabricated percentage from milestone names. If reporting completion percentage, define the denominator (approved acceptance criteria), count only verified items, and link the evidence.

## 6. File and interface index (maintain as code is added)

| Kind | Canonical location | Owner | Status / purpose |
|---|---|---|---|
| Master requirements | `docs/specifications/Healthcare_Platform_Master_Specification_V1.md` | Product/clinical stakeholders | Draft |
| Engineering rules | `AGENTS.md` | Engineering | Present on work branch |
| Change checklist | `FEATURE_CHECKLIST.md` | Engineering | Present on work branch |
| Implementation plan | `docs/planning/Healthcare_Platform_Implementation_Plan.md` | Engineering | Draft |
| Policy framework | `docs/policies/Healthcare_Platform_Policies.md` | Security/privacy/clinical | Draft |
| Terms of Use | `docs/legal/Healthcare_Platform_Terms_of_Use.md` | Legal | Draft; not approved |
| API contract | TBD (`openapi/` or `docs/api/`) | Backend | Missing |
| Database migrations | TBD | Backend | Missing |
| Event contracts | TBD | Backend | Missing |
| Shared types | TBD | Full stack | Missing |
| Test suites | TBD | QA/engineering | Missing |
| Deployment/runbooks | TBD | Operations | Missing |

**Add a row** when introducing a new public interface, cross-module contract, migration directory, service entry point, or operationally critical file. For ordinary leaf files, prefer a module README plus a link from this index rather than listing every generated file.

## 7. API, database, and event change ledger

| ID | Type | Contract / schema | Path | Tenant/auth implications | Status |
|---|---|---|---|---|---|
| — | API | No API implemented | — | Authorization not implemented | Not started |
| — | DB | No migrations implemented | — | Tenant constraints not implemented | Not started |
| — | Event | No event contracts implemented | — | No outbox or consumers | Not started |

For every future API/schema/event change, record: identifier and version, owning module, exact path, migration or compatibility strategy, access control, relevant tests, and rollout/backfill impact. Never mark destructive database changes complete without rollback/recovery evidence.

## 8. Verification and release evidence

| Verification area | Latest evidence | Status |
|---|---|---|
| Local setup/build | No application build exists | Not run |
| Unit/integration tests | No test suite exists | Not run |
| Cross-tenant authorization | No tests exist | Not run |
| Clinical workflow validation | No signed clinical UAT | Not run |
| Hardware interoperability | No device certification matrix | Not run |
| Security scanning/pentest | No recorded results | Not run |
| Load/scale tests | No measured workload | Not run |
| Backup restoration | No restore drill | Not run |
| CI/CD | No verified pipeline run | Not run |
| Legal/privacy review | Drafts not approved | Pending |

Record future evidence as a link to the relevant test file, CI run, artifact, or signed approval, including date, environment, commit SHA, pass/fail counts, and limitations. Never paste PHI or secret-bearing logs.

## 9. Open decisions, risks, and blockers

| ID | Decision / risk | Owner | Status | Required resolution |
|---|---|---|---|---|
| DEC-001 | Tenant-scoped versus global patient identity | Product/clinical/security | Open | Define identity linking and lawful sharing |
| DEC-002 | Iraqi and other applicable regulatory obligations | Legal/clinical | Open | Jurisdiction-specific review |
| DEC-003 | Supported analyzers, barcode scanners, and printers | Laboratory/engineering | Open | Inventory real models and protocols |
| DEC-004 | Offline workflow and conflict resolution | Clinical/engineering | Open | Decide permitted offline actions |
| DEC-005 | Hosting region, data residency, backup RPO/RTO | Operations/legal | Open | Document constraints and targets |
| DEC-006 | Insurance and finance scope for first launch | Product/finance | Open | Approve V1 boundary |
| DEC-007 | First pilot laboratory and clinical acceptance owners | Product/clinical | Open | Identify pilot and sign-off criteria |
| RISK-001 | Inaccurate auto-release or analyzer results | Clinical/engineering | Open | QC gates, validation and human review |
| RISK-002 | Cross-tenant or cross-patient disclosure | Security/engineering | Open | Explicit access model and negative tests |
| RISK-003 | Documentation mistaken for working software | All contributors | Open | Enforce evidence-based status vocabulary |

## 10. Progress log (append-only summary)

Format: `YYYY-MM-DD | change | affected paths/modules | verification/evidence | next step`. Keep entries short and factual; detailed history belongs in Git commits and PRs. Do not rewrite history to hide setbacks; correct errors with a new entry.

- **2026-11-05** | Initial requirements and governance documents added on `docs/healthcare-foundation-v1`; `main` unchanged | `AGENTS.md`, `FEATURE_CHECKLIST.md`, `docs/**` | Six GitHub file commits and PR #1 opened; no application tests performed | Review draft documentation and complete missing governance files.
- **2026-11-05** | Added initial living project map on the same documentation branch | `PROJECT_MAP.md` | Repository branch tree inspected; map documents current versus proposed paths | Keep map synchronized with every future code, documentation, and verification change.

## 11. Agent handoff template

When an AI agent finishes a task, include this compact handoff in the PR/commit description or task report (not as an unsupported success claim):

```markdown
### Agent handoff
- Goal / requirement IDs:
- Branch and commit:
- Changed files / modules:
- API / DB / event contract changes:
- Security, tenant, privacy, and clinical impact:
- Checks actually run (command, result, environment):
- Checks not run and why:
- Known issues / risks:
- PROJECT_MAP.md updates made:
- Next smallest actionable task:
```

## 12. Map integrity rules

- **One canonical map:** this root file. Module READMEs may provide detail, but must link here; avoid conflicting progress trackers.
- **Update atomically:** feature code and corresponding map edits should land together, not in unrelated commits.
- **Evidence before status:** implementation, verification, release, and clinical approval are separate states.
- **Paths must exist:** distinguish `Current` from `Proposed` and verify renamed/deleted paths.
- **Changes are traceable:** use requirement IDs, issue/PR references, commit SHAs, and test artifacts where available.
- **No silent drift:** stale or uncertain information is marked `Unverified` with an owner and next check.
- **No sensitive data:** never store secrets or personal health information in repository documentation.
- **Review cadence:** check this map on every change and perform a full consistency audit before each release.

**End of living map.**

## 13. Repository foundation change log — 2026-11-05

**Status:** Implemented on feature branch, pending review and merge. Not production validated.

- Confirmed PR #1 merged into `main`, including original seven Markdown documents.
- Added `.gitignore`, `.editorconfig`, `.gitattributes`, `.env.example`, `.github/CODEOWNERS`, and PR template.
- Added `.github/workflows/project-map.yml` to require a changed `PROJECT_MAP.md` for every PR/push diff against `main`. **Limitation:** detects map edits, not factual accuracy; branch protection and required checks must be enabled separately by the repository owner. No workflow run verified yet.
- Added proposed architecture, database, API, roadmap, ADR instructions, threat model, deployment and disaster recovery documentation. These are **drafts** and do not represent implemented systems.
- Expanded root `README.md` to navigate the project.
- **Application modules:** Not started. **Tests/builds/deployment:** Not run. **Clinical and legal approvals:** Pending.
- **Next actions:** Review PR, configure branch protection and required status checks, validate workflow on GitHub Actions, approve architecture decisions, then scaffold Laravel/React.

### Newly tracked paths (created on feature branch)

| Path | State |
|---|---|
| `.github/workflows/project-map.yml` | Current on branch; CI not yet run |
| `.github/CODEOWNERS` | Current on branch; protection not configured |
| `.github/pull_request_template.md` | Current on branch |
| `.gitignore`, `.editorconfig`, `.gitattributes`, `.env.example` | Current on branch |
| `docs/architecture/{SYSTEM_ARCHITECTURE,DATABASE_DESIGN,API_CONTRACTS}.md` | Drafts on branch |
| `docs/planning/ROADMAP.md` | Draft on branch |
| `docs/decisions/README.md` | Instructions on branch |
| `docs/security/THREAT_MODEL.md` | Draft on branch |
| `docs/operations/{DEPLOYMENT,DISASTER_RECOVERY}.md` | Drafts on branch |


## 14. Evidence-based scaling and security design update — 2026-11-05

**Branch:** `docs/evidence-based-scalability-security-v1`; **status:** documentation proposals pending review. **No application code, load tests, security tests or production deployment performed.**

### Decisions and priority
- **P0 approved design direction (implementation not started):** authoritative MySQL clinical transactions; tenant/branch authorization on every boundary; transactional outbox; idempotent durable consumers; bounded retries and dead-letter handling; edge/application rate limits; PHI-safe audit and logs; isolation of queue workloads.
- **P1 planned:** OpenTelemetry instrumentation, measured SLOs, cache stampede controls for permitted non-authoritative data, read projections/selective CQRS, performance and failure testing.
- **P2 deferred pending evidence:** Kafka/Debezium/CDC, independent Go/Rust services, microservice-per-database, SPIFFE/SPIRE, Envoy service mesh, OPA sidecars and multi-region active-active clinical writes.
- **Prohibited as unsupported claims:** zero data loss, zero downtime, deterministic latency, absolute memory safety or guaranteed cache stampede elimination.
- **Clinical rule:** no eventually consistent read model may authorize or finalize a clinical result release, amendment or specimen custody action.

### Added draft files
| Path | Status |
|---|---|
| `docs/architecture/SCALABILITY_STRATEGY.md` | Proposed, not benchmarked |
| `docs/architecture/EVENT_PROCESSING.md` | Proposed, not implemented |
| `docs/architecture/CACHING_STRATEGY.md` | Proposed, not tested |
| `docs/security/ZERO_TRUST_ARCHITECTURE.md` | Proposed, not audited |
| `docs/operations/OBSERVABILITY.md` | Proposed, not deployed |
| `docs/testing/PERFORMANCE_TEST_PLAN.md` | Proposed, not executed |
| `docs/decisions/0001-modular-monolith-first.md` | Proposed ADR; owner approval required |

### Next steps and verification
Review and merge the docs PR; obtain ADR approval; implement and independently test P0 patterns during application scaffolding. Configure required checks and branch protection; map-change CI only checks presence of edits, not correctness. No CI run has been verified for this branch.


## 15. Implementation Blueprint V1.0 — 2026-11-05

- **File:** `/IMPLEMENTATION_BLUEPRINT.md` — current on `docs/implementation-blueprint-v1` branch, not yet merged to `main`.
- **Status:** Proposed engineering baseline, **not** implemented, tested, clinically validated or approved for production.
- **Contents:** Proposed monorepo structure; module ownership and dependency boundaries; conceptual tenant-safe database constraints and migration order; draft API inventory and conventions; clinical state machines; security/queue/frontend/operations plans; M0–M7 milestones; test evidence and human approval gates.
- **Milestone M0:** Not started. First tasks are approve critical ADRs/runtime versions, scaffold Laravel and React, configure synthetic local MySQL/Redis, add CI, and prove reproducible setup with actual tests.
- **Milestones M1–M7:** Not started. All proposed `apps/`, `packages/` and `infrastructure/` paths remain **nonexistent** until created by future commits.
- **Human blockers:** Clinical workflows, data residency, tenant FK and identifier design, session/mobile strategy, device/printer matrix, retention and release approvals.
- **Evidence:** GitHub file commit only; no application builds, load tests, integration tests or security checks were run for this document change.
- **Agent instruction:** Read `IMPLEMENTATION_BLUEPRINT.md` after `PROJECT_MAP.md` and `AGENTS.md`; update the map with real evidence alongside every milestone.


## 16. S0 Security Foundation V1 — 2026-11-05

- **Status:** Proposed security design gate, pending human review and merge. **No application code or security tests implemented or executed.**
- **New paths:** `docs/security/SECURITY_FOUNDATION_S0.md`, `AUTHORIZATION_MATRIX.md`, `DATA_PROTECTION_STANDARD.md`, `SECURE_SDLC.md`, `INCIDENT_RESPONSE_PLAN.md`, `SECURITY_TEST_MATRIX.md`, and `docs/decisions/0002-tenant-isolation.md`.
- **Updated paths:** `IMPLEMENTATION_BLUEPRINT.md`, `AGENTS.md`, `PROJECT_MAP.md`, `README.md`.
- **Open decisions:** Tenancy data boundary and composite FKs, MFA/session lifecycle, clinical authorization, PHI encryption/retention/residency, audit integrity, incident owners, CI enforcement and independent testing.
- **Next:** Review S0 with engineering/security/clinical/privacy/operations owners; record approvals and blockers. Begin low-risk M0 scaffolding; do not implement blocked identity, patient schema or clinical access assumptions.
- **Evidence:** GitHub documentation commits only. No CI execution, penetration test, clinical approval or production release evidence.


## 17. Quality foundation — 2026-11-05
- **Branch:** `engineering/quality-gates-v1`; pending PR and merge.
- **New executable checks:** `scripts/quality_gate.py`, `tests/test_quality_gate.py`, `.github/workflows/quality-foundation.yml`.
- **New governance:** `docs/quality/TEST_STRATEGY.md`, `QUALITY_GATES.md`, `TEST_EVIDENCE.md`, `REQUIREMENT_TRACEABILITY.md`.
- **Coverage:** 17 testing categories and milestone-specific M0–M7 requirements. Repository-contract CI is defined, but application tests remain BLOCKED/NOT RUN until application code exists.
- **Verification:** GitHub workflow status and runtime execution must be checked separately. No Laravel, React, database, clinical, security or load test execution is claimed by these files.
- **Next:** Implement M0 application scaffolding and replace NOT RUN evidence with real commands, artifacts and commit SHAs. Configure required branch protection after CI is verified.


## 18. Predevelopment validation — 2026-11-05
- **Branch:** `engineering/preflight-database-validation`; pending review.
- **New paths:** `docs/governance/PREDEVELOPMENT_DECISIONS.md`, `docs/decisions/0003-database-engine-comparison.md`, `tests/database/mysql_tenant_isolation.sql`, `tests/database/postgres_tenant_isolation.sql`, `scripts/test_database_isolation.sh`, `.github/workflows/database-isolation-prototype.yml`.
- **Executable scope:** synthetic two-tenant MySQL composite-FK and PostgreSQL RLS adversarial prototype; GitHub Actions results pending. This does not prove complete application tenant isolation.
- **Open gates:** accountable named reviewers, accepted ADRs, canonical repo layout, MFA/clinical authorization approvals, full P0 mapping, M0 application and M1 security vertical slice.
- **Next:** inspect CI results; fix failures; request owner approvals; implement M0 once non-sensitive foundation decisions are resolved.


## 19. Performance and request management specification — 2026-11-06
- **Branch:** `docs/performance-request-management-v1`, pending PR.
- **New:** `docs/architecture/PERFORMANCE_AND_REQUEST_MANAGEMENT.md` covering SQL indexing, query plans, pagination, skeleton/lazy loading, TanStack Query proposal, parallel requests, deduplication, cancellation, retries, scoped caching, clinical concurrency and performance tests.
- **Updated:** `IMPLEMENTATION_BLUEPRINT.md`, `docs/quality/REQUIREMENT_TRACEABILITY.md`, `PROJECT_MAP.md`.
- **Status:** Design and acceptance criteria only; application components and performance tests NOT RUN. Do not report installed libraries, completed UX or achieved SLOs.


## 20. Security, performance and reliability hardening V2 — 2026-11-06
- **Branch:** `docs/performance-security-hardening-v2` (PR pending).
- **Added:** `docs/architecture/PERFORMANCE_SECURITY_HARDENING_V2.md` with P0/P1/P2 architecture controls, proposed measurable targets and HARD-* verification cases.
- **Updated:** `IMPLEMENTATION_BLUEPRINT.md`, `docs/quality/REQUIREMENT_TRACEABILITY.md` and this map.
- **Status:** Proposed design and acceptance contract, not implementation. No HARD-* application tests executed. Owner decisions and M0/M1 implementation remain outstanding.

## 2026-11-09 — Platform administration specification (proposed)
Added `docs/architecture/PLATFORM_ADMINISTRATION_AND_PROVISIONING.md` defining global identity, Super Admin provisioning, tenant-scoped Organization Admin, lab-only module entitlement, invitation lifecycle, proposed schema/API, revocation and negative test requirements. Linked from authorization matrix and implementation blueprint. **Status: documentation only; not implemented, tested, approved or released.** Next: S0 sign-offs, DB ADR, executable OpenAPI and IAM implementation/tests.

## 2026-11-09 — IAM Foundation V2 specification
Added `docs/architecture/IAM_FOUNDATION_V2.md` as canonical proposed logical identity/membership/role schema and IAM policy contract; cross-linked from implementation blueprint, database design, API contracts and authorization matrix. Resolves **documentation conflict** between simplified `memberships.role` and normalized scoped `organization_memberships`/`role_assignments` design. Includes authentication lifecycle, session/MFA/recovery, platform/tenant permissions, versioned API candidates, state machines and IAM-001–IAM-016 acceptance tests. **Documentation only: no DDL, endpoints, test execution, S0 approval or production readiness.**

## 2026-11-09 — IAM authorization prototype (not Laravel integration)
Added `backend/app/Domain/Iam/AuthorizationDecision.php`, `tests/iam/authorization_decision_test.php`, and `.github/workflows/iam-policy-prototype.yml`. Prototype is a pure PHP policy decision helper with 13 proposed runnable scenarios and GitHub Actions syntax/test job. **Not a full authorization engine:** inputs must be obtained from verified server-side context; no Laravel app, authentication, MFA, database migrations, invitations or API routes are implemented. CI execution and test outcomes not yet verified; no production use until S0/ADR approval and integration/security tests.

## 2026-11-12 — Preliminary Laravel IAM schema draft
Added `backend/database/migrations/2026_11_12_000001_create_iam_foundation_tables.php` (proposed IAM tables and composite tenant-aware references) and `backend/README.md` (explicit implementation limitations). **Status: incomplete and unverified.** No Laravel bootstrap, migration execution, Composer dependencies, credential/session/MFA services, platform bootstrap or production-grade authorization. S0/ADR 0002 approvals outstanding. Do not run against real data before review and database tests.

## 2026-11-12 — High Availability, Business Continuity & Disaster Recovery V2
Added `docs/architecture/HIGH_AVAILABILITY_BCP_DR_V2.md` (failure-domain architecture, recovery design and REL-001–REL-012 evidence gates) and `docs/operations/HIGH_AVAILABILITY_BCP_DR_V2.md` (operator runbooks, backup/PITR, monitoring, clinical-safe failover and HA-001–HA-014 drills). Updated `docs/operations/DISASTER_RECOVERY.md` and `docs/architecture/SYSTEM_ARCHITECTURE.md` cross-references. **Documentation only:** no infrastructure deployed, backups configured, recovery drills run or RTO/RPO demonstrated; S0 and legal/clinical approvals pending.

## 2026-11-12 — Reliability foundation V1 executable tooling
Added `scripts/reliability/check_backup.py`, synthetic tests at `tests/reliability/test_backup_check.py`, `.github/workflows/reliability-foundation.yml` and `docs/operations/RELIABILITY_IMPLEMENTATION_V1.md`. Checks local backup artifact SHA-256/freshness only; **not** actual backup creation, verified restoration, deployed HA, failover, encryption or RTO/RPO proof. No PHI used. S0/ADR approvals and provider decisions remain open.

## 2026-11-12 — PostgreSQL encrypted logical backup prototype
Added `scripts/reliability/postgres_encrypted_backup.py`, `tests/reliability/test_postgres_encrypted_backup.py`, and `docs/operations/POSTGRESQL_BACKUP_RUNBOOK.md`. MySQL-specific backup prototype removed from this branch. **Not deployed, restored, or integration tested**; no WAL archival, PITR, immutable offsite storage or proven RTO/RPO. PostgreSQL choice supplied by project owner; repository ADR 0003 still requires formal update and approval.

## 2026-11-12 — PostgreSQL canonical decision alignment
Updated ADR 0003 to owner-selected PostgreSQL and ADR 0002 to PostgreSQL RLS/composite-FK tenancy; added `docs/operations/POSTGRESQL_PITR_IMPLEMENTATION_PLAN.md`; corrected IAM migration header and appended supersession notes to database, system architecture and HA/DR docs. This is documentation and a migration warning, **not** executable RLS, WAL archiving, PITR or production PostgreSQL integration evidence. Formal security/DBA/privacy approvals remain open.

## 2026-11-12 — PostgreSQL executable isolation integration
Added `tests/database/postgres_rls_integration.sql`, `.github/workflows/postgresql-rls-integration.yml`, and `docs/operations/POSTGRESQL_IMPLEMENTATION_STATUS.md`. Tests a synthetic non-owner role, FORCE RLS, transaction-local context, cross-tenant denial and composite FK. This is a disposable CI fixture, **not** production Laravel RLS, WAL/PITR, physical backups, deployed HA or verified recovery.

## 2026-11-12 — PostgreSQL IAM RLS policy draft
Added `backend/database/postgresql/001_iam_rls_policies.sql` and `docs/security/POSTGRESQL_RLS_RUNTIME_CONTRACT.md`. Policy script targets six organization-scoped IAM tables, requires transaction-local trusted tenant context, and does not implement runtime Laravel integration or protect global tables. **Not executed against actual IAM schema, not approved for PHI or production.**

## 2026-11-12 — Tenant transaction runtime prototype
Added `backend/app/Domain/Iam/TenantTransaction.php`, `tests/iam/tenant_transaction_test.php`, `.github/workflows/tenant-transaction.yml`, and `docs/security/TENANT_TRANSACTION_IMPLEMENTATION.md`. Standalone PHP/PDO transaction-local PostgreSQL tenant context with fake-PDO tests only; no Laravel integration, live DB tests, real-schema RLS coverage or clinical deployment.

## 2026-11-12 — Laravel PostgreSQL tenant adapter contract
Added `backend/app/Domain/Iam/LaravelTenantTransaction.php`, `tests/iam/laravel_tenant_transaction_test.php`, `.github/workflows/laravel-tenant-adapter.yml` and `docs/security/LARAVEL_TENANT_CONTEXT_INTEGRATION.md`. Laravel connection adapter uses transaction-local parameterized PostgreSQL tenant context; contract tests use a fake Illuminate connection. **No Composer/Laravel bootstrap, live PostgreSQL test, or production authorization integration**; requires security review.

## 2026-11-12 — Live PostgreSQL PDO/RLS integration CI
Added `tests/database/live_tenant_setup.sql`, `tests/database/live_tenant_transaction_test.php`, `.github/workflows/postgresql-live-tenant.yml`, and `docs/quality/POSTGRESQL_LIVE_INTEGRATION_SCOPE.md`. Tests synthetic RLS and transaction-local context against PostgreSQL 16 with real PDO connection. **Not** Laravel bootstrap, real IAM migrations, clinical PHI or backup/PITR/failover testing; review CI before marking passed.

## 2026-11-12 — Live PostgreSQL tenant isolation CI fixture
Added `tests/database/live_tenant_setup.sql`, `tests/database/live_tenant_transaction_test.php`, `.github/workflows/postgresql-live-tenant.yml`, and `docs/quality/POSTGRESQL_LIVE_INTEGRATION_SCOPE.md`. Tests real PostgreSQL 16 PDO transaction-local context, non-owner RLS, cross-tenant write rejection, composite FKs, and connection reuse using synthetic data. Not Laravel bootstrap, actual IAM schema, physical backup/PITR or production HA. Check CI evidence before declaring success.

## 2026-11-12 — Laravel PostgreSQL API scaffold
Added `backend/composer.json`, `backend/artisan`, `backend/bootstrap/`, `backend/routes/`, `backend/public/index.php`, `backend/.env.example`, a service provider, bootstrap smoke CI and `backend/README_LARAVEL_BOOTSTRAP.md`. Framework installation/boot, Composer lockfile, real PostgreSQL migrations, RLS authorization and PHI workflows remain unverified or incomplete. Do not deploy with clinical data.

## 2026-11-13 — IAM authorization gate (PR #23)
- Added `backend/app/Domain/Iam/OrganizationPermissionGate.php` with fail-closed, transaction-scoped permission evaluation for active organization membership, organization status, roles, permissions, branch access and enabled modules.
- Added `backend/docs/IAM_INTEGRATION_STATUS.md` documenting integration contract and remaining security blockers.
- Added `.github/workflows/iam-gate-syntax.yml` for PHP syntax validation.
- Status: initial authorization component only; **not** integrated with real authentication, production PostgreSQL roles, clinical audit logs or full live IAM migration tests. Do not deploy with PHI.

## 2026-11-13 — Arabic public LI-System identity website
- Added `website/index.html`, `website/styles.css`, `website/app.js`: static Arabic RTL Bootstrap 5.3 landing page with accessible mobile navigation, responsive layout, illustrative dashboard, feature/workflow/security sections and Windows/iOS/Android release cards.
- Download buttons remain **disabled** until signed Windows packages and verified official iOS/Android store listings exist. No invented links or app release claims.
- Added `website/README.md` (deployment, security, skeleton-loading policy) and `.github/workflows/website-static.yml` (basic static assertions). Actual browser accessibility, mobile UI, CDN integrity and deployment validation remain outstanding.
- The page is marketing-only; no PHI, authentication or clinical data routes are exposed.

## 2026-11-13 — GitHub Pages trial preview deployment (cancelled; historical)
- Added `.github/workflows/website-pages.yml`: publishes the static `website/` directory via GitHub Pages on `main` changes or manual workflow dispatch, with least-privilege Pages and OIDC permissions.
- Preview address expected after GitHub Pages is enabled: `https://7spc.github.io/LI-system/` (not verified live). Repository Pages source must be configured to **GitHub Actions**; publication may require owner authorization or repository visibility eligibility.
- Do not treat a marketing preview as a secure clinical production deployment. No patient data, credentials or private endpoints belong on Pages.

## 2026-11-13 — Cancel repository website hosting automation
- Owner requested cancellation of GitHub Pages and Cloudflare deployment because the website is hosted elsewhere.
- Removed `.github/workflows/website-pages.yml`; closed unmerged Cloudflare preview PR #26. No Cloudflare workflow exists on main.
- Preserved every file under `website/` and `.github/workflows/website-static.yml` without modification. Website validation continues; deployment to the external host is managed separately.
- Verification: compare website tree and static-check workflow blob hashes against the parent revision; inspect the change set for only deployment-workflow removal and this map update. No backend or database behavior changes.
- Rollback: revert this change and explicitly reauthorize hosting setup before restoring deployment automation. Historical failed Pages runs remain in Actions history.
