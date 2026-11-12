# High Availability, Business Continuity & Disaster Recovery V2

**Status:** Proposed design, not deployed or tested. **Scope:** LI-System, Iraq-first multi-tenant LIS, future healthcare modules. **Owners:** Infrastructure/SRE, security/privacy, clinical safety, engineering, product. **Approval gates:** S0-04, S0-05, S0-06, S0-09, S0-10; database isolation ADR 0002; residency/legal review.

## 1. Objectives and scope
Preserve patient safety, clinical integrity, confidentiality and availability across server, storage, network, operator, software and regional failures. A second server is not sufficient: prevent split-brain writes, stale authorization, silent result loss, backup compromise and unverified clinical acknowledgements. Do not promise zero downtime or zero data loss.

### Proposed service-level objectives (require sign-off and measured proof)
| Class | Example | Initial RTO | Initial RPO | Priority |
|---|---|---|---|---|
| A: clinical writes | specimen receipt, result entry, approval | <= 60 min disaster | <= 5 min disaster | Restore correctness before writes |
| B: clinical reads | patient lookup, released reports | <= 60 min disaster | <= 5 min disaster | Allow verified read-only if safe |
| C: ancillary | analytics, notifications, exports | <= 4 h | <= 1 h | Can degrade safely |
For ordinary app-node failure, target recovery within 2 minutes via health-checked load balancing; this is a proposed engineering objective, not measured. RTO/RPO apply to a declared disaster; replication and backups may have different recovery points. Define measurement boundaries and exclusions in SLO review.

## 2. Failure domains and deployment topology
- Edge: resilient DNS, TLS termination, WAF/DDoS mitigation and managed load balancer with independent health checks.
- Compute: >=2 stateless Laravel app instances across independent availability zones/failure domains; >=2 queue workers with bounded concurrency. No PHI in ephemeral local storage.
- Database: one authoritative MySQL writer and at least one replica/standby in separate failure domain; automatic failover only with a validated quorum/fencing strategy and provider-specific guarantees. Application must never write to two primaries. Use GTID/consistent replication configuration where supported, and explicitly test lag and promotion semantics.
- Redis: HA Redis for cache/queues/session coordination only with documented persistence and failover behavior; do not use ephemeral Redis as the sole durable source for clinical jobs, approvals or audit.
- Storage: encrypted private object storage with versioning and separate failure-domain replication where residency permits; validate report/object consistency with DB metadata and checksums.
- Secrets and keys: managed KMS/HSM or equivalent, independent backups and tested recovery of decryption capability; least-privilege workload identities and audited emergency access.
- Recovery site: isolated secondary zone/region or provider/account with proven capacity and lawful residency; no specific region selected before Iraqi privacy/legal and latency review.
- Avoid a single shared power/network/identity/control-plane failure domain. Inventory upstream DNS, CA, email/SMS, analyzer interfaces and vendor dependencies.

## 3. Failure behavior and clinical safety
| Failure | Expected behavior | Validation |
|---|---|---|
| App node dies | Drain/reroute healthy traffic; retry only idempotent requests | Kill one node during active writes |
| Primary DB dies | Stop writes; verify fencing and replication position; promote one candidate; reconnect safely | Forced failover + consistency audit |
| Replica lag | Monitor lag; do not route critical read-after-write to stale replica | Simulate delayed replica |
| Redis fails | Fail closed on unverified session/authz state; durable outbox protects committed events | Restart Redis under load |
| Queue worker dies | Retry idempotently with backoff, DLQ and manual reconciliation | Terminate mid-job |
| Object storage unavailable | Block report finalization/download if artifact unavailable; preserve order/result state | Storage outage and replay |
| Network partition | Reject unsafe writes; no split brain; do not trust stale tenant/role caches | Partition primary and standby |
| Power/internet outage at lab | UPS + documented downtime paper workflow, reconciliation and dual verification | Clinical tabletop and drill |
| Bad deploy/schema change | Canary/rolling deploy; expand-contract DB migration; rollback compatible code | Deployment rollback drill |
| Ransomware/credential theft | Isolate access; immutable offsite backups; rotate credentials; forensic preservation | Recovery tabletop and clean restore |
| Region/provider outage | Controlled DR activation and traffic cutover after integrity checks | Full-site simulation |

**Write acknowledgement rule:** return success only after authoritative durable transaction commit. Use idempotency keys for create/approve operations, unique business constraints, optimistic concurrency/versioning and a transactional outbox. Never silently replay an approval or overwrite signed clinical results. During uncertainty, prefer safe maintenance/read-only mode over divergent writes.

## 4. Backup strategy and recoverability
- MySQL: automated encrypted full backups plus continuous/binlog-based point-in-time recovery (PITR), with retention tiering approved by clinical/privacy/legal owners. Backup schedule must support <=5 min *measured* RPO, accounting for log shipping and failure detection.
- Object storage: versioning, immutable retention/object lock where available, replication and regular checksum reconciliation. Clinical PDFs and metadata must restore to a mutually consistent point.
- Configuration: version-controlled infrastructure definitions, encrypted secret metadata, schema versions, analyzer configuration and signed deployment artifacts; never put raw secrets in Git.
- Isolation: separate backup account/project, credentials, access roles and immutable retention; production admin compromise must not permit immediate deletion of all backups.
- Encryption: TLS in transit and encryption at rest, key custody, rotation, key backup and restore verification; key loss can make otherwise valid backups unusable.
- Restore verification: at least monthly automated restore in an isolated non-production environment with synthetic/de-identified data; quarterly operator-led full workflow drill; annual full-site exercise. Frequencies are proposals for approval.
- Evidence: backup success/failure, age of last restorable point, restore duration, row/object counts, referential integrity, cross-tenant boundary checks, cryptographic checksums and clinical workflow reconciliation.
- Never restore production PHI into uncontrolled test environments.

## 5. Monitoring and response
Monitor availability, HTTP error rate, p95/p99 latency, saturation, DB replication lag, writer identity, disk capacity, Redis health, queue age/DLQ, backup freshness, PITR coverage, object checksums, certificate expiry, auth/session anomalies, audit delivery and tenant-isolation denials. Use redacted telemetry: no PHI, credentials, tokens or report payloads.

Alert routing: on-call primary/secondary with escalation; severity SEV-1 for clinical write outage, suspected integrity breach or PHI compromise; SEV-2 for redundancy loss, excessive replication lag or missed backups; SEV-3 for noncritical degradation. Define thresholds and notification windows before deployment. Provide incident commander, clinical lead, security/privacy lead and communications owner. Preserve evidence and follow legal notification requirements.

## 6. Failover runbook (operator-controlled until proven safe)
1. Declare incident and freeze dangerous writes; notify clinical operations.
2. Identify authoritative last committed position; collect DB and app health/replication evidence.
3. Fence old primary and confirm it cannot accept writes; prevent split brain.
4. Select candidate standby with verified data position; document potential RPO.
5. Promote exactly one writer; rotate service discovery/connections and invalidate stale caches/sessions as required.
6. Run read-only integrity checks: tenant boundaries, audit/outbox continuity, result versions, specimen state, object/report references.
7. Enable restricted writes only after clinical and incident-lead approval; reconcile ambiguous in-flight operations via idempotency keys.
8. Communicate restored scope and any residual data gap; rebuild redundancy before closing incident.
Never promote blindly or automatically retry non-idempotent clinical approvals.

## 7. Disaster restore runbook
1. Isolate compromised environment and preserve forensic evidence.
2. Provision clean infrastructure from reviewed IaC; validate IAM/KMS and legal residency.
3. Select known-good full backup + verified binlog/PITR target; record chosen timestamp and expected loss window.
4. Restore database, objects, secrets/configuration and durable outbox in dependency order; replay safely.
5. Verify integrity, permissions, tenant isolation, audit chain, report checksums and representative clinical workflows.
6. Reconcile external analyzer messages, laboratory downtime records and notification delivery; quarantine uncertain clinical transactions.
7. Obtain sign-off from incident commander, security/privacy and clinical safety before write traffic.
8. Cut over DNS/load balancer; monitor error budgets; publish incident report and corrective actions.

## 8. Testing and release gates (NOT EXECUTED)
| ID | Required exercise | Acceptance evidence |
|---|---|---|
| HA-001 | Kill one app instance under active requests | No unauthorized response; target node failover measured |
| HA-002 | Terminate primary DB | Single writer, fenced former primary, verified recovery time and loss |
| HA-003 | Force replica lag / split-network | No stale critical approvals or split-brain writes |
| HA-004 | Restart Redis/session service | No bypass of authz, lost durable clinical transaction or leaked session |
| HA-005 | Kill queue worker after DB commit | Exactly-once business effect through idempotency/outbox |
| HA-006 | Corrupt/delete stored report | Versioned restoration and checksum reconciliation |
| HA-007 | Restore PITR to selected timestamp | Timed RTO/RPO evidence; tenant and clinical integrity verified |
| HA-008 | Compromise production backup credentials | Immutable isolated copy survives attempted deletion |
| HA-009 | Simulate whole-site outage | Documented DR cutover and operational sign-off |
| HA-010 | Roll back faulty app/schema release | Safe expand-contract compatibility and recovery |
| HA-011 | Laboratory offline workflow | Reconciliation without duplicate orders/results/approvals |
| HA-012 | Rotate/lose KMS credentials | Recovery without exposing keys or losing backup decryptability |
| HA-013 | Tenant A/B data validation after restore | No cross-tenant disclosure or incorrect reassociation |
| HA-014 | Full restore under peak-data-scale assumptions | Capacity, storage and cost benchmark recorded |
All exercises require actual logs, timings, screenshots/artifacts, independent review and explicit pass/fail. Current status for each: **Not run**.

## 9. Implementation milestones
- **DR0 — Decisions:** classify data, approve SLO/RTO/RPO, residency, topology, backup retention, budget, RACI and ADR 0002; S0-09 remains open until evidence.
- **DR1 — Foundation:** infrastructure as code, health/readiness checks, deploy/rollback strategy, telemetry and on-call runbooks.
- **DR2 — Data protection:** managed DB backups+PITR, immutable object backups, KMS recovery, restore automation and evidence.
- **DR3 — HA:** multi-zone compute, single-writer DB failover/fencing, Redis/queue resilience and read-only degradation.
- **DR4 — Exercises:** HA-001–HA-014, full-site restore, clinical approval and measured objectives before PHI go-live.
No service-level promise is valid until tests demonstrate it. Design is intentionally provider-neutral; pricing and geographic selection require a separate evidence-based comparison.

## Database engine supersession (2026-11-12)
All earlier references to MySQL primary/standby, binlogs, GTID, or MySQL backups in this historical V2 blueprint are superseded by **PostgreSQL** primary/standby, streaming replication, physical base backups and WAL/PITR. See ADR 0003 and `POSTGRESQL_PITR_IMPLEMENTATION_PLAN.md`. Do not implement the superseded MySQL instructions.
