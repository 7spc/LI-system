# Healthcare Integrated System — Master Specification V1.0
**Status:** Baseline proposal for requirements approval; not an implemented or clinically validated product.  
**Date:** 2026-11-05  
**Repository:** `7spc/LI-system`  
**Scope assumption:** Multi-tenant SaaS serving independent laboratories and their branches; patient data shared across tenants only with explicit lawful authorization.  
**Owners to assign:** Product, laboratory medical director, clinical safety officer, security/privacy lead, engineering lead, operations lead, local legal counsel.

## 1. Purpose and decision log
Build a production-oriented laboratory information system (LIS), then extend through versioned contracts into clinics, pharmacy, e-prescribing and broader patient records. Reduce preventable errors through verification and traceability; never claim zero medical errors. This document is the normative requirements baseline after stakeholder approval. Conflicts must be resolved by an architecture decision record (ADR) and approved change control.

**Locked architectural direction:** Laravel modular monolith + MySQL InnoDB + Redis cache/queues + transactional outbox + React/TypeScript/Vite/Bootstrap + Tauri desktop + Capacitor mobile + private object storage. Device integrations use a restricted local agent. No automatic execution of user-uploaded PHP plugins.

**Unresolved approvals:** Iraqi legal/regulatory obligations; data residency; patient verification process; exact laboratory analyzers and label printers; test catalogs and reference ranges; critical value escalation policy; financial/tax rules; retention schedule; RTO/RPO/SLOs; offline actions; electronic signature legal requirements; accreditation scope. These are launch blockers until formally decided.

## 2. Users, organizations and authorization
Actors: platform operator, tenant owner, branch manager, receptionist, phlebotomist, laboratory technician, reviewer, authorized approving clinician, cashier, inventory officer, ordering clinician, patient, support auditor, device identity. All roles are tenant/branch scoped except explicitly governed platform roles. Enforce resource relationship and purpose-of-use checks in addition to RBAC. Cross-tenant support access is exceptional, time-limited, logged and approved.

## 3. Numbered functional and nonfunctional requirements
Priority convention: **P0** = required for initial safe laboratory production; **P1** = operational first-release requirement; **P2** = planned expansion. Each requirement has a testable acceptance condition. IDs are stable and must be referenced by issues, code, tests and release evidence.

### Identity and tenancy
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **IDN-001** | P0 | **Tenant provisioning and lifecycle:** Tenant owner can create an organization through verified onboarding; tenant state controls access. | Provision, suspend and restore a tenant without exposing any other tenant data. |
| **IDN-002** | P0 | **Membership and branch roles:** Staff may have multiple tenant/branch memberships; permissions are evaluated for the active context. | A user belonging to A and B cannot access A records while acting in B. |
| **IDN-003** | P0 | **MFA and session security:** Require MFA for privileged clinical and financial staff; secure sessions, recovery, device revocation. | Revoked session cannot use any protected endpoint; MFA enforcement tested. |
| **IDN-004** | P0 | **Patient identity matching:** Use verified identifiers, duplicate candidate review, controlled merges and reversals. | Potential duplicate is flagged; merge retains full provenance and audit trail. |
| **IDN-005** | P0 | **Patient access governance:** Patient accounts link to verified patient records with approved verification workflow. | Unlinked or wrongly linked account cannot view a report. |
| **IDN-006** | P0 | **Emergency access:** Break-glass requires justification, time limit, restricted roles and retrospective review. | Access produces prominent audit and alert; expired access denied. |
| **IDN-007** | P0 | **Cross-facility sharing:** Sharing between independent tenants requires lawful basis, scoped authorization and audit. | No cross-tenant record is visible without a valid sharing grant. |

### Laboratory catalog and orders
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **CAT-001** | P1 | **Versioned test catalog:** Define tests, panels, codes, specimen types, methods, units, precision and effective dates. | Old reports retain the exact catalog version used. |
| **CAT-002** | P1 | **Reference intervals:** Store lab/method/age/sex-relevant intervals with effective dates and clinical approval. | Correct interval and unit shown for each validated test case. |
| **ORD-001** | P0 | **Order lifecycle:** Draft, confirmed, collected, processing, review, released, cancelled and amended states. | Illegal state transitions are rejected and audited. |
| **ORD-002** | P0 | **Order changes:** Support add-on tests, cancellation, priority changes and partial completion. | Amendments preserve prior state, pricing and actor. |
| **ORD-003** | P0 | **Order idempotency:** Client retries use idempotency keys to avoid duplicate orders and charges. | Repeated submission produces one business order. |
| **ORD-004** | P2 | **Send-out orders:** Track referral laboratories, custody, expected turnaround and imported reports. | Returned external result is marked with provenance and reviewed. |

### Specimens and devices
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **SPC-001** | P0 | **Specimen identity:** Unique non-reused identifiers and barcode payload with no sensitive patient details. | Duplicate identifiers fail database and application checks. |
| **SPC-002** | P0 | **Two-identifier collection:** Require positive patient verification and collection metadata. | Mismatched patient confirmation blocks collection. |
| **SPC-003** | P0 | **Chain of custody:** Track collection, receipt, transfer, storage, rejection and disposal events. | Every transition has actor, location, timestamp and reason. |
| **SPC-004** | P0 | **Label controls:** Printer templates, calibration, reprints and unreadable-label handling. | Reprint is traceable and does not create a new specimen. |
| **DEV-001** | P1 | **Analyzer adapters:** Isolated adapters per device/protocol with signed local agent and authenticated messages. | Unknown or malformed analyzer messages are quarantined. |
| **DEV-002** | P1 | **Analyzer reconciliation:** Map device codes, specimen IDs, units, flags and duplicate message IDs. | Unmatched sample or duplicate message cannot silently enter results. |
| **DEV-003** | P1 | **Equipment maintenance:** Track calibration, downtime, maintenance and device availability. | Disallowed analyzer status prevents automated result acceptance. |

### Results and clinical safety
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **RES-001** | P0 | **Observation provenance:** Store original instrument/manual values, units, method, source, time and author. | Original raw observation remains available after correction. |
| **RES-002** | P0 | **Result validation:** Validate units, precision, QC status, reference ranges, delta checks and plausibility rules. | Invalid unit/QC result is quarantined, not approved. |
| **RES-003** | P0 | **Multi-stage review:** Support configurable technical validation and authorized clinical sign-off. | Unauthorized or self-conflicting approval is denied per policy. |
| **RES-004** | P0 | **Critical values:** Facility-approved thresholds trigger escalation, acknowledgement and fallback communication. | Unacknowledged critical alert escalates on configured timer. |
| **RES-005** | P0 | **Amendments:** Released report corrections produce new versions with reason and reviewer. | Prior report stays traceable and patient sees amended status. |
| **RES-006** | P0 | **Report generation:** Generate bilingual printable A4 reports with QR verification that reveals no PHI publicly. | Verification confirms authenticity without exposing private results. |
| **RES-007** | P0 | **Clinical downtime:** Document paper fallback, reconciliation, double-checks and exception review. | Re-entered downtime result links to original paper record. |

### Patient, clinician and notifications
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **PAT-001** | P1 | **Patient report access:** Patients see only verified, released reports with version history. | Patient cannot access draft or other-patient report. |
| **PAT-002** | P2 | **Patient history:** Display longitudinal reports with source facility and permitted sharing boundaries. | Cross-facility data obeys explicit grants. |
| **DOC-001** | P2 | **Doctor access:** Doctor views/orders only under relationship, assignment or sharing grant. | Unrelated clinician denied even with valid account. |
| **NOT-001** | P0 | **Transactional outbox:** Persist clinical release event and outbox record in one MySQL transaction. | Worker crash/retry does not lose accepted event. |
| **NOT-002** | P0 | **Private notifications:** SMS/push contain minimal message and authenticated deep link, not result details. | Payload inspection contains no clinical value or diagnosis. |
| **NOT-003** | P1 | **Reliable delivery:** Idempotent workers, retry limits, dead letters, delivery status and provider outages. | Repeated event does not send duplicate unintended alert. |
| **NOT-004** | P1 | **Realtime channels:** Per-user/per-tenant channel authorization and reconnect-safe state fetch. | Cross-tenant subscription rejected. |
| **NOT-005** | P1 | **Patient preferences:** Separate optional communications from mandatory clinical/safety notifications. | Opt-out never suppresses mandatory safety escalation. |

### Billing, inventory and operations
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **FIN-001** | P1 | **Facility pricing:** Versioned price lists, panels, discounts, taxes where applicable. | Invoice preserves price at order time. |
| **FIN-002** | P1 | **Invoices and payments:** Support partial payments, refunds, voids, receipt numbering and reconciliation. | Financial changes are ledgered and cannot silently overwrite. |
| **FIN-003** | P1 | **Cashier shifts:** Opening/closing, cash counts, discrepancies and approvals. | Mismatch generates exception requiring review. |
| **INV-001** | P1 | **Lot and expiry tracking:** Reagents and consumables tracked by lot, expiry, location and supplier. | Expired or recalled lot cannot be allocated where prohibited. |
| **INV-002** | P1 | **Consumption tracking:** Usage records for tests, QC, wastage and stock adjustment. | Inventory movement is traceable to cause and actor. |
| **INV-003** | P2 | **Purchasing:** Purchase orders, receipts, supplier returns and reorder alerts. | Received stock reconciles to purchase order. |
| **OPS-001** | P1 | **Executive dashboards:** Tenant-filtered revenue, turnaround, test mix and workload metrics. | Metrics reconcile with source transactions and tenant scope. |
| **OPS-002** | P1 | **Localization:** Arabic/English RTL/LTR, accessible typography, units and local date handling. | Representative screens and reports pass bilingual review. |

### Platform and engineering
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **PLT-001** | P0 | **Versioned APIs:** OpenAPI-defined REST contracts with backward compatibility policy. | Generated TypeScript client matches API contract tests. |
| **PLT-002** | P0 | **Modular boundaries:** Each module owns its tables, events, services, migrations and tests. | Architecture tests reject forbidden imports/table access. |
| **PLT-003** | P1 | **Feature entitlements:** Feature activation is tenant-scoped and only approved code is deployed. | Disabled module endpoints reject access. |
| **PLT-004** | P1 | **Web desktop mobile:** React/Vite/Bootstrap web, Tauri staff desktop, Capacitor patient mobile. | Supported-platform smoke tests pass on target OS versions. |
| **PLT-005** | P1 | **Local device agent:** Signed, least-privilege agent with authenticated IPC and bounded offline buffer. | Untrusted app cannot send privileged device commands. |
| **PLT-006** | P1 | **Offline restrictions:** Only specifically approved offline actions; deterministic reconciliation, no last-write-wins for clinical results. | Conflict scenario does not overwrite approved clinical data. |
| **PLT-007** | P1 | **Schema upgrades:** Expand-migrate-contract with migration ownership and tested recovery. | Mixed-version compatibility tests pass. |
| **PLT-008** | P1 | **Observability:** PHI-safe metrics, logs, traces, alerting, operational dashboards. | Synthetic failures generate actionable alerts without PHI leakage. |
| **PLT-009** | P1 | **Scale planning:** Performance model for 10M accounts, 100k active users, 10TB logical data. | Load/soak tests meet approved SLOs on production-like datasets. |
| **PLT-010** | P1 | **Recovery:** Encrypted backups, PITR, failover, restore drills and approved RTO/RPO. | Timed restoration proves target objectives. |

### Security, privacy and governance
| ID | Priority | Requirement | Acceptance evidence |
|---|---|---|---|
| **SEC-001** | P0 | **Tenant isolation:** Verified tenant context and deny-by-default resource authorization across HTTP, queues and exports. | Cross-tenant attack matrix yields zero unauthorized access. |
| **SEC-002** | P0 | **Secure defaults:** TLS, CSP, CSRF, secure cookies, parameterized SQL, input/output validation. | ASVS-mapped security tests and scans pass. |
| **SEC-003** | P0 | **Secrets and keys:** Managed secrets, rotation, key access separation and encrypted storage/backups. | No secret in source/build/logs; rotation drill passes. |
| **SEC-004** | P0 | **Audit and evidence:** Record clinical reads/edits, approvals, exports, admin actions and break-glass. | Tamper detection and access review demonstrate accountability. |
| **SEC-005** | P0 | **Retention and rights:** Jurisdiction-specific schedules, legal holds, access requests and lawful deletion workflows. | Retention and deletion cases reviewed by counsel and tested. |
| **SEC-006** | P0 | **Incident response:** Triage, containment, clinical impact review, notification decision and recovery. | Tabletop exercise meets response objectives. |
| **SEC-007** | P0 | **Supplier governance:** Assess SMS, push, hosting, payment and analytics processors; data transfer controls. | Vendor register and signed agreements approved. |
| **SEC-008** | P0 | **Agent coding controls:** Read AGENTS.md, inspect project, threat-model, test, report evidence, prohibit production PHI in prompts. | CI rejects unauthorized change and missing required evidence. |
| **SEC-009** | P0 | **Release approval:** Clinical owner, security, operations and product sign-off for risk-appropriate releases. | No clinical release without signed checklist. |

## 4. Module ownership and contracts
| Module | Owns | Public contracts/events | Forbidden coupling |
|---|---|---|---|
| Identity/Tenancy | users, memberships, tenants, branches | VerifiedTenantContext, UserIdentity | No other module writes membership tables |
| PatientRegistry | patients, identifiers, facility records | PatientResolved.v1, patient lookup service | No direct patient table joins from external modules |
| Catalog/Orders | test definitions, orders, order items | OrderPlaced.v1, OrderChanged.v1 | No direct writes to results |
| Specimens | specimens, custody, labels | SpecimenCollected.v1, SpecimenRejected.v1 | No direct report approval |
| DeviceIntegration | devices, messages, adapter mappings | AnalyzerResultReceived.v1 | No direct insertion of approved results |
| Results/Approval | observations, revisions, report versions, approvals | ReportReleased.v1, CriticalValueDetected.v1 | No bypass of review service |
| Notifications | outbox consumers, deliveries, preferences | NotificationRequested.v1 | No PHI in external payload |
| Billing | invoices, payments, shifts | InvoicePaid.v1 | No untracked mutation of clinical order |
| Inventory | lots, movements, purchasing | StockLow.v1 | No silent negative inventory |
| Audit | access/security event evidence | AuditRecord service | No deletion by application roles |

**Contract requirements:** Each module declares owner, version, dependencies, permissions, tenant scope, events, API schemas, migrations, data classification, tests, rollback strategy. Use semantic event names with explicit schema versions, idempotency keys, correlation IDs and bounded retry policies. Modules must not query another module’s private tables. Enforcement requires architecture/static tests and code review.

## 5. Canonical data model and integrity rules
**Control plane:** `users`, `tenants`, `facilities`, `memberships`, `roles`, `permissions`, `role_assignments`, `tenant_data_locations`, `plans`, `entitlements`, `module_versions`. **Clinical plane:** `patients`, `patient_identifiers`, `facility_patient_records`, `test_definitions`, `test_panels`, `reference_intervals`, `lab_orders`, `lab_order_items`, `specimens`, `specimen_events`, `device_messages`, `observations`, `observation_revisions`, `reports`, `report_versions`, `report_approvals`, `critical_alerts`. **Operational:** `invoices`, `payments`, `cashier_shifts`, `inventory_items`, `reagent_lots`, `stock_movements`, `notifications`, `notification_deliveries`, `outbox_events`, `inbox_receipts`, `audit_events`.

**Integrity rules:** tenant-scoped composite keys and indexes for business data; no cross-server FK assumptions; unique barcode IDs; patient identity merges are auditable and reversible where feasible; original instrument messages preserved; exact decimal representations and units; versioned reference ranges; append-only clinical revisions; approved report amendments never overwrite earlier versions; financial adjustments are ledgered; patient-access joins always require relationship authorization. Large PDF reports stored in private object storage with metadata and integrity hashes in MySQL.

## 6. API and integration contract baseline
| Method | Route | Authorization / semantics |
|---|---|---|
| `POST` | `/api/v1/patients` | Verified tenant staff; identity match check; idempotent |
| `GET` | `/api/v1/patients` | Purpose-limited authorized search; rate-limited |
| `POST` | `/api/v1/lab-orders` | Authorized ordering staff; idempotency key |
| `POST` | `/api/v1/specimens/{id}/collect` | Two identifiers; collection permission |
| `POST` | `/api/v1/specimens/{id}/receive` | Chain-of-custody transition |
| `POST` | `/api/v1/lab-orders/{id}/results` | Provenance, QC and validation; no direct approval |
| `POST` | `/api/v1/reports/{id}/approve` | Clinical approval policy; concurrency version check |
| `POST` | `/api/v1/reports/{id}/amend` | Controlled amendment reason and authorization |
| `GET` | `/api/v1/patient/reports` | Verified patient relationship; released versions only |
| `GET` | `/api/v1/notifications` | Authorized recipient only |
| `POST` | `/api/v1/device-messages` | Device identity, signature, replay protection |

Publish OpenAPI 3.x specs, stable error codes, schema validation, pagination, ETags/version checks where applicable, idempotency headers, audit correlation IDs, and client version compatibility. Use FHIR mapping for Patient, ServiceRequest, Specimen, Observation and DiagnosticReport where integration requires it; FHIR is not the internal transactional schema. Analyzer protocols require device-specific verification (HL7 v2, ASTM, serial/TCP or vendor protocol).

## 7. Clinical workflow state machines
**Order:** draft -> confirmed -> collected/partially collected -> processing -> awaiting review -> released; alternate transitions include cancelled, rejected and amended. **Specimen:** requested -> collected -> received -> processing -> retained/disposed; rejected or lost states require incident reason. **Result:** captured -> quarantined/validated -> reviewed -> approved -> released; amended results create a new report version. **Critical value:** detected -> assigned -> contacted -> acknowledged -> closed; overdue stages escalate. State transitions must be authorized, atomic, audited and tested against concurrent requests.

**Vertical slice acceptance:** receptionist resolves patient; order is priced and created; collector verifies two identifiers; unique label prints and scans; specimen is received; analyzer/manual observation is validated with correct unit/QC; authorized reviewer signs; immutable report version generated; outbox event committed; patient gets private alert and authenticates to view/download; all transitions auditable. Exercise mismatched samples, duplicate requests, device outage, unauthorized access, failed delivery and amendment cases.

## 8. Frontend and device packaging
Monorepo: `apps/api` Laravel; `apps/staff` React web; `apps/patient` React web/mobile; `apps/desktop` Tauri shell; `mobile/patient-capacitor`; `packages/api-client`, `ui`, `auth`, `device-contracts`; `services/device-agent`; `infrastructure`, `docs`, `tests`. Shared UI is not shared authorization: backend is authoritative. Use signed desktop installers and app-store-signed mobile builds. Define supported Windows, Android, iOS, macOS and Linux versions based on actual users and device tests. Arabic/English RTL/LTR and accessible keyboard workflows are V1 requirements.

**Offline:** start online-first; approved local queue only for non-final clinical actions after threat analysis. Encrypt local cache, set TTL, bind to device identity, prevent clinical last-write-wins, and require reconciliation on reconnect. Device agent runs least privilege with authenticated IPC and explicit allowlisted commands.

## 9. Security, privacy, cookies and legal policy mapping
| Policy / procedure | Engineering implementation | Approval owner |
|---|---|---|
| Privacy notice | Purposes, recipients, legal basis, patient rights, transfers | Legal/privacy |
| Cookie policy | Inventory essential/auth cookies; consent controls for optional tracking | Legal/privacy |
| Terms of service | Facility contracts, acceptable use, responsibilities | Legal/product |
| Clinical data sharing | Relationship/consent and emergency access workflows | Clinical/legal |
| Medical record retention | Jurisdiction-specific schedules, legal holds and disposal | Clinical/legal |
| Incident response | Breach containment, evidence, notification decisions | Security/legal |
| Access control | MFA, least privilege, periodic access reviews | Security/clinical |
| Vendor management | SMS, hosting, payment, analytics processor review | Security/legal |
| Backup and disaster recovery | PITR, immutable/offsite copies, restoration drills | Operations |
| AI development policy | No production PHI in prompts; mandatory independent checks | Engineering/security |

**Do not publish draft policies as legally approved.** Maintain an actual cookie inventory; essential authentication cookies generally need different treatment from optional analytics/marketing cookies. Determine local Iraqi regulatory and professional obligations with qualified counsel and medical leadership; do not assume HIPAA/GDPR apply universally.

## 10. Nonfunctional service targets and measurement
Provisional targets for stakeholder approval: standard read API p95 <= 200 ms; standard write API p95 <= 400 ms; availability >= 99.95%; routine queue delay p95 <= 30 s; regional RTO <= 60 min; RPO <= 5 min. Targets exclude clinically complex or third-party operations until individually budgeted. These are **not achieved benchmarks**. Test realistic arrival patterns, 5k/15k/30k req/s scenarios as relevant, 100k concurrent connected/active clients, 72-hour soak, production-like 10 TB logical distribution, restore/failover, notification bursts, and workstation printing. Scale only after capacity evidence.

## 11. Verification and traceability
Each requirement must map to: owner, design artifact, code module, unit/integration/security/clinical tests, test run identifier, evidence location, reviewer, status, and release version. The following is a minimum matrix template:

| Requirement | Test case | Evidence | Reviewer | Status |
|---|---|---|---|---|
| IDN-002 | TENANT-ISOLATION-01 | TBD | Security | Not run |
| SPC-002 | SAMPLE-IDENTITY-01 | TBD | Clinical | Not run |
| RES-004 | CRITICAL-ESCALATION-01 | TBD | Clinical | Not run |
| NOT-001 | OUTBOX-REPLAY-01 | TBD | Engineering | Not run |
| PLT-010 | RECOVERY-RESTORE-01 | TBD | Operations | Not run |

**Test layers:** unit; integration; contract; architecture boundary; database migration; security (IDOR/BOLA, mass assignment, tenant leaks, session abuse); accessibility and RTL; desktop/mobile/device integration; clinical UAT; performance/soak; chaos/failover; restore drills. No invented passing results. CI failures are blockers, not warnings to ignore.

## 12. Delivery phases and exit gates
| Phase | Scope | Deliverables | Exit gate |
|---|---|---|---|
| 0 | Discovery and approvals | Clinical workflows, regulatory mapping, hardware inventory, risk register, stakeholder sign-off | Approved PRD/SRS, clinical safety plan, test devices and legal decision log |
| 1 | Engineering foundation | Monorepo, CI, Laravel, React, tenancy, auth, auditing, API schemas | Cross-tenant negative tests, build/release reproducibility, security baseline |
| 2 | Clinical LIS vertical slice | Registry, catalog, orders, specimens, result entry, review, report | End-to-end clinically signed UAT including failures and amendments |
| 3 | Patient delivery and finance | Notifications, patient access, billing, receipts, basic inventory | Privacy, delivery retry, financial reconciliation and recovery tests |
| 4 | Devices and desktop | Tauri, label printing, analyzer adapter, agent, restricted offline | Real hardware compatibility, downtime and reconciliation validation |
| 5 | Production hardening | Backups, monitoring, penetration testing, load and DR exercises | Signed release evidence and independent clinical/security approval |
| 6 | Controlled expansion | Clinics, pharmacy, prescriptions, inter-facility exchange | New contracts, legal review and no LIS regression |

## 13. Production go/no-go checklist
- [ ] Clinical director approves workflows, reference intervals, QC and critical thresholds
- [ ] Legal/privacy sign-off on applicable laws, contracts, consent and retention
- [ ] Device compatibility validated on actual printers/analyzers
- [ ] All P0 requirements implemented with linked passing evidence
- [ ] Threat model and independent penetration/security review completed
- [ ] Cross-tenant/role/record access matrix passes
- [ ] Clinical UAT including specimen mismatch, downtime, amendments and critical escalation passes
- [ ] Backups restored successfully and RTO/RPO measured
- [ ] Load and soak tests meet approved SLOs
- [ ] Incident, downtime and rollback runbooks rehearsed
- [ ] Audit, monitoring and alerting verified
- [ ] Signed artifacts, controlled release and on-call ownership in place

## 14. Agent execution rules (normative)
- Read this specification, AGENTS.md, module contracts and relevant code before changing anything.
- Propose impact analysis, security/clinical risk, affected tables/events/APIs and migration strategy before coding.
- Implement only one bounded feature at a time; avoid speculative features or dependencies.
- Enforce tenant and patient-relationship authorization on every path, including workers and exports.
- Never expose production patient data to prompts, logs, telemetry or fixtures.
- Use versioned contracts, idempotent consumers, transaction-safe outbox, safe schema migrations.
- Require explicit clinical sign-off for medical interpretation, thresholds, QC and report release logic.
- Run actual tests; report commands, outputs, coverage and limitations truthfully.
- Do not weaken policies or tests to pass CI; request approval for risk exceptions.
- Do not deploy or mutate production without authorized human approval.

## 15. Decision register and change control
| Decision | Current state | Required approver |
|---|---|---|
| Independent multi-tenant laboratories | Assumed; confirm | Product owner |
| Cross-tenant patient sharing | Default deny | Clinical + legal |
| Arabic/English first release | Proposed | Product + clinical |
| Hardware brands/models | Unknown | Laboratory operations |
| Clinical reference intervals/QC | Unknown | Medical director |
| Hosting region and residency | Unknown | Legal + security |
| Electronic signatures | Unknown | Legal + clinical |
| Offline scope | Restricted by default | Clinical + security |
| SLO/RTO/RPO values | Provisional | Operations + product |

**Change control:** Assign each change a requirement ID, owner, risk tier, ADR where architectural, migration plan, security/clinical test evidence and release approval. Any change to approved clinical behavior requires medical director review. This specification is versioned; no silent requirement deletion.

## 16. Out-of-scope for LIS V1
Full clinic EHR, pharmacy dispensing, electronic prescriptions, insurance claims processing, AI diagnosis, autonomous clinical decisions, unrestricted cross-provider medical record exchange, and universal analyzer support. Reserve contracts and data ownership now; deliver later through separately validated modules.

## 17. References and companion artifacts
Companion project files: `Healthcare_Platform_Implementation_Plan.md`, `Healthcare_Platform_Policies.md`, and Enterprise AI Engineering Constitution V4. This specification supersedes high-level informal design notes where inconsistent **after formal approval**. International standards for evaluation: ISO 15189, ISO 27001, OWASP ASVS, HL7 FHIR; applicability and certification must be assessed, not presumed.