# Integrated Healthcare Platform — Implementation Plan

**Version:** 1.0  
**Date:** 5 November 2026  
**Status:** Proposed engineering blueprint; not yet implemented or clinically validated  
**Scope:** Multi-tenant laboratory information system (LIS) with future clinic, pharmacy and patient services  
**Target platforms:** Web, Windows/macOS/Linux desktop, Android and iOS

## 1. Executive decision

Build a **Laravel modular-monolith backend** and two **React + TypeScript** applications: a staff/laboratory portal and a patient portal. Use **Vite** to build both; **Bootstrap** for responsive UI; **Tauri** to package the staff app for desktop; **Capacitor** to package the patient app for Android/iOS; **MySQL** as the clinical system of record; and **Redis** for cache, throttling and background queues. Use private object storage for report PDFs and other documents. The backend, not the frontend, is authoritative for medical workflow transitions.

This is a pragmatic starting design, not proof of 10-million-user capacity. Capacity, medical safety and regulatory suitability must be established with real testing and clinical review.

## 2. Architecture and boundaries

```text
Staff React web app ──────┐
Staff React + Tauri ───────┤
Patient React web app ─────┼── HTTPS / versioned Laravel API
Patient React + Capacitor ─┘                 │
                               Identity / Tenant / Authorization
                                            │
                    Patient Registry / LIS / Reports / Inventory
                                            │
                     MySQL + Outbox | Redis queues | Object storage
                                            │
                     Notification workers / Realtime gateway

Tauri desktop → restricted local device agent → barcode printers,
scanners, serial/TCP analyzers (approved device adapters only)
```

**Key boundaries:** Every request resolves an authenticated identity and authorized facility/tenant. Business modules communicate through public contracts and versioned events. The local device agent has no direct database access. Clinical state changes run through Laravel application services. Patient data must not be shared between facilities without a lawful, authorized workflow.

## 3. Technology responsibilities

- **React + TypeScript:** Accessible staff and patient user interfaces, typed API usage, reusable feature packages.
- **Vite:** Local development and optimized frontend builds; not an application server in production.
- **Bootstrap:** Consistent, responsive forms, tables, navigation and design tokens; accessibility still requires testing.
- **Tauri:** Signed desktop packaging and narrow, allowlisted native capabilities for staff workstations.
- **Capacitor:** Native mobile packaging, push integration and platform-specific secure storage for patient apps.
- **Laravel/PHP:** Authentication, tenant authorization, clinical domain services, APIs, policies, audit, scheduling and queue jobs.
- **MySQL/InnoDB:** Transactional patient, specimen, order, result and report records with constraints and indexes.
- **Redis:** Cache, rate limiting and Laravel queues; not the sole durable record of clinical events.
- **Private object storage:** Encrypted report artifacts and attachments, with short-lived authorized retrieval.

## 4. Repository layout

```text
healthcare-platform/
  apps/
    api/                       # Laravel API and domain modules
    staff/                     # React/TypeScript staff UI
    patient/                   # React/TypeScript patient UI
    desktop/src-tauri/         # Tauri shell for staff
  mobile/patient-capacitor/    # Android/iOS wrapper
  packages/
    api-client/                # Generated OpenAPI client
    ui/                        # Shared UI components
    auth/                      # Auth client contracts
    device-contracts/          # Device message schemas
  services/device-agent/      # Restricted, signed local service
  infrastructure/             # Compose, CI, deployment, monitoring
  docs/                       # ADRs, threat models, clinical validation
  tests/                      # E2E, security, contract, performance
  AGENTS.md                   # Agent engineering constitution
```

Use a pnpm workspace for JavaScript packages. Keep Laravel Composer dependencies separate. Share API contracts and reusable UI, but do not force the patient and laboratory applications to have identical workflows.

## 5. Laravel domain modules and ownership

- **Identity:** Users, credentials, MFA, sessions, account recovery and revocation.
- **Tenancy:** Organizations, facilities, memberships, roles and tenant routing.
- **PatientRegistry:** Verified identity, facility-local medical record numbers, matching and duplicate resolution.
- **LaboratoryCatalog:** Test definitions, panels, methods, units, reference intervals and effective dates.
- **LaboratoryOrders:** Requests, order items, clinician attribution, priority and order lifecycle.
- **Specimens:** Unique barcode IDs, collection, receipt, transfers, rejection and custody events.
- **LaboratoryResults:** Analyzer imports, observations, QC checks, revisions and abnormal/critical flags.
- **ReportApproval:** Professional review, sign-off, release and amendments.
- **Notifications:** Templates, consent/preferences, delivery adapters, retries and read status.
- **DeviceIntegration:** Approved instrument mappings, inbound messages, deduplication and reconciliation.
- **Inventory:** Reagent lots, expiry, stock movements, thresholds and consumption.
- **Billing/Reporting/Audit:** Financial transactions, analytics projections and append-only evidence.
- **Clinics/Pharmacy:** Future modules behind stable APIs and entitlement flags.

Each module owns its migrations and tables, exports only explicit interfaces/events, and has unit, integration, authorization and contract tests. No module may update another module's private tables directly.

## 6. Clinical LIS workflow and acceptance rules

1. **Patient registration:** Search existing identities; verify identifiers; handle duplicates with controlled merge processes.
2. **Order creation:** Choose tests/panels, record facility, clinician, priority, pricing and collection requirements.
3. **Specimen collection:** Verify at least two patient identifiers, create unique specimen IDs, print and scan labels.
4. **Specimen custody:** Track collected, received, transferred, rejected, processed and stored/disposed states with timestamps and actors.
5. **Result acquisition:** Capture manual or instrument values with method, units, device, operator and source timestamps.
6. **Validation:** Apply versioned reference intervals and QC policy; detect critical values and mapping anomalies; require appropriate review.
7. **Approval:** Authorized clinician/lab professional signs a specific report version; enforce optimistic locking or transactional locking.
8. **Release:** Commit approved version plus outbox event atomically; generate protected report artifact.
9. **Patient delivery:** Notify with a generic alert; patient authenticates to view/download; archive audit history.
10. **Correction:** Never overwrite a signed result silently; issue an amended version with reason and traceable approver.

**Clinical safety:** Barcodes and automation reduce risk but do not guarantee zero errors. Critical results require documented escalation and acknowledgement, not merely push/SMS. Clinical workflows, reference ranges, and analyzer interfaces require qualified laboratory validation.

## 7. Initial database schema

**Control-plane tables:** `users`, `tenants`, `facilities`, `tenant_memberships`, `roles`, `permissions`, `role_assignments`, `subscriptions`, `entitlements`, `tenant_data_locations`.

**Clinical tables:** `patients`, `patient_identifiers`, `facility_patient_records`, `test_definitions`, `test_panels`, `reference_intervals`, `lab_orders`, `lab_order_items`, `specimens`, `specimen_events`, `observations`, `observation_revisions`, `reports`, `report_versions`, `report_approvals`.

**Operations tables:** `notifications`, `notification_deliveries`, `notification_preferences`, `devices`, `device_messages`, `integration_errors`, `reagent_lots`, `stock_movements`, `outbox_events`, `inbox_receipts`, `audit_events`.

**Constraints:** Tenant-owned rows carry `tenant_id` and composite tenant-scoped indexes/foreign keys wherever feasible. Use UUID/ULID or another collision-resistant identifier for externally visible specimen/report references; never assume a barcode alone establishes authorization. Use `DECIMAL` and explicit units for measurements needing exact representation. Use idempotency keys and unique constraints for device messages, orders and deliveries. Store immutable history for approved reports. Avoid cross-shard foreign-key assumptions.

**Scaling path:** Begin with one managed MySQL primary and appropriate read replicas, monitor query plans, add indexing and partition/archival strategies based on evidence, then tenant-shard or isolate databases as needed. A 10 TB logical dataset requires additional capacity for indexes, replicas, backups, logs and restore headroom.

## 8. Proposed API contracts

```text
POST /api/v1/patients
GET  /api/v1/patients?search=...
POST /api/v1/lab-orders
POST /api/v1/specimens/{id}/collect
POST /api/v1/specimens/{id}/receive
POST /api/v1/lab-orders/{id}/results
POST /api/v1/reports/{id}/approve
GET  /api/v1/patient/reports
GET  /api/v1/notifications
```

Define OpenAPI request/response schemas, validation, pagination, error semantics, idempotency, authorization and versioning before implementing clients. Generate the TypeScript API client from the contract. Do not trust a client-provided tenant identifier without server-side membership verification.

## 9. Notification design

**Transactional path:** Approve report → store approved report version and `outbox_events` in the same MySQL transaction → outbox publisher queues event → notification worker resolves recipient and channel → push/SMS/email/in-app delivery → status and retry recorded. This prevents the common failure where the report commits but the notification event is lost before enqueueing.

Use separate queues and worker pools for urgent operational alerts, routine patient notifications and document generation. Apply bounded exponential backoff, dead-letter review, idempotent consumers and delivery metrics. Use authorized WebSocket channels for in-app updates with REST polling fallback. Do not include test results or other sensitive clinical content in push/SMS previews.

## 10. Desktop and medical equipment integration

Start with Windows laboratory workstations. Test the exact barcode scanner and label printer models; keyboard-wedge scanners may need no special driver, while USB/serial/TCP analyzers need dedicated adapters. A signed local device agent should run with minimal privileges, authenticate to Laravel, validate message schemas, buffer only explicitly supported offline operations, and produce auditable logs. Supported protocols may include HL7 v2, ASTM and vendor-specific interfaces. Never accept an analyzer value without verifying specimen association, method mapping, units, QC status and duplicate-message handling.

## 11. Security, privacy and tenancy

- Require MFA for privileged staff, strong session management, secure recovery and timely revocation.
- Verify active tenant/facility membership and resource-level authorization on every protected operation; test cross-tenant IDOR/BOLA and mass assignment.
- Apply least privilege, prepared queries, input validation, output encoding, CSP, CSRF protection where relevant and rate limits.
- Use TLS, encrypted disks/object storage, managed secrets and restricted network access.
- Audit patient record views, exports, clinical edits, sign-offs, administrative changes and emergency access.
- Use explicit patient-sharing policies, consent/other lawful basis as applicable, and verified identity matching across facilities.
- Use signed builds and allowlisted device capabilities; never permit arbitrary production PHP plugin uploads.
- Ensure AI coding agents do not receive unrestricted real patient data or production secrets.
- Verify applicable Iraqi healthcare, privacy, laboratory, medical record and electronic signature requirements with local professionals before go-live.

## 12. Offline, reliability and disaster recovery

Allow only carefully defined offline workflows such as limited specimen collection and label printing, with encrypted local queues, reconciliation and clear operator status. Do not use last-write-wins for clinical results or approvals. Specify outage procedures and prohibit unsafe offline approval until clinically validated. Use multi-zone deployment, monitored backups, point-in-time MySQL recovery, immutable backup access boundaries and scheduled restore drills. Define business-approved RTO/RPO and prove them by recovery exercises.

## 13. Performance and 10-million-user capacity planning

The user count is not a throughput requirement. Model active staff sessions, patient report views, analyzer messages, PDF generation, notification bursts and WebSocket connections independently. Establish representative workload mixes, data distributions, latency SLOs and cost budgets. Use indexed queries, server-side pagination, virtualized tables, bounded jobs, horizontally scalable Laravel workers and separate real-time/notification capacity. Cache only with privacy-safe tenant-aware keys and invalidation. Run load, burst, soak, failover and 10 TB-equivalent data tests; publish measured results rather than claiming capacity in advance.

## 14. Delivery roadmap and gates

**Phase 0 — Discovery (2–4 weeks, planning estimate):** Validate laboratory workflows with professionals; inventory analyzers/printers; determine regulatory obligations; agree MVP and threat model. **Gate:** approved requirements and clinical safety cases.

**Phase 1 — Foundation (4–8 weeks):** Monorepo, Laravel API, React staff UI, MySQL/Redis, Docker, CI/CD, identity, tenancy, RBAC, audit, module contracts. **Gate:** reproducible builds and passing cross-tenant tests.

**Phase 2 — LIS vertical slice (8–14 weeks):** Patient → order → barcode → specimen → result → approval → protected PDF. **Gate:** end-to-end clinical acceptance, traceable revisions and security tests.

**Phase 3 — Patient experience (4–8 weeks):** Patient portal, Capacitor apps, notifications, secure reports and delivery tracking. **Gate:** mobile usability, privacy and notification failure testing.

**Phase 4 — Desktop and devices (6–12 weeks):** Tauri packaging, label printers, scanners, first approved analyzer adapter, safe offline scope. **Gate:** hardware tests on actual devices and signed release pipeline.

**Phase 5 — Production hardening (6–10 weeks):** Monitoring, penetration tests, disaster recovery, operational training, performance benchmarks, staged pilot. **Gate:** formal clinical, security and operational sign-off.

**Phase 6 — Expansion (ongoing):** Multi-branch, inventory, clinics, pharmacy, interoperability (FHIR mappings where appropriate). **Gate:** versioned contracts and non-regression of LIS safety workflows.

Durations are illustrative and overlap may be possible; they are not a staffing or delivery commitment.

## 15. AI agent engineering constitution — mandatory controls

1. Inspect repository, existing module contracts and tests before changing code.
2. Produce feature impact analysis: data ownership, tenant isolation, authorization, migration, event/API compatibility and rollback.
3. Never bypass public module contracts or mutate another module's private tables.
4. Enforce tenant scope and object authorization on HTTP handlers, jobs, exports, search and device ingestion.
5. Require independent tests for cross-tenant access, privilege escalation, mass assignment and IDOR.
6. Version clinical report changes and preserve provenance, audit and correction history.
7. Require backward-compatible expand–migrate–contract schema upgrades and bounded backfills.
8. Pin dependencies, run SAST, secret scans, dependency audits, type checks, tests and architecture checks in CI.
9. Never weaken tests, invent test results or declare medical safety without clinical validation.
10. Use feature flags and canary rollouts; require human approval for high-risk releases.
11. Keep real patient data and production credentials outside AI agent environments unless specifically approved and protected.
12. Record test commands, outcomes, unresolved risks and deployment evidence in every change report.

## 16. Minimum production acceptance checklist

- [ ] Clinical workflows signed off by qualified laboratory professionals.
- [ ] Patient and specimen identification tested for mislabeling and duplicate scenarios.
- [ ] Cross-tenant, role, resource and patient-sharing authorization tests pass.
- [ ] Result approval, correction and critical-result escalation tests pass.
- [ ] Transactional outbox, retry, idempotency and outage tests pass.
- [ ] Actual target printer/scanner/analyzer models pass compatibility testing.
- [ ] Backup restoration, failover and disaster recovery objectives demonstrated.
- [ ] Security assessment and applicable regulatory/legal review completed.
- [ ] Load and soak tests meet agreed SLOs on representative data.
- [ ] Monitoring, incident response, support and staged rollout procedures are operational.

## 17. Decisions still required

1. First-release geography and applicable healthcare compliance requirements.
2. Whether patients can belong to several independent facilities and how record sharing is authorized.
3. Exact Windows versions, printer models, scanner models and analyzer vendors/protocols.
4. Hosting region, data residency, availability and recovery objectives.
5. SMS/push vendors, patient identity verification and consent policy.
6. Team size, budget, pilot laboratories and first-release deadline.

**Bottom line:** Build and validate the LIS vertical slice first. Preserve strict clinical, tenant and module boundaries so pharmacy, clinic and wider ecosystem capabilities can be added without rewriting the core.