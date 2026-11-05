# LI-system — Performance, Security and Reliability Hardening V2
**Status:** Proposed implementation contract, not deployed capability. **Date:** 2026-11-06.
**Prerequisites:** S0 approvals and database/tenant isolation ADRs. Complements PERFORMANCE_AND_REQUEST_MANAGEMENT.md.

## Engineering principles
1. Patient safety and correct authorization outrank latency. No stale cache or client-side state may authorize clinical actions.
2. Enforce tenant and branch scope across APIs, SQL, queues, cache, object storage, audit and device integration; deny by default.
3. Benchmark against representative synthetic datasets and workload profiles. No 10M-user, 100k-concurrent or 10TB capacity claim without reproducible evidence.
4. Keep a modular monolith until independently measured constraints justify service extraction.

## P0 — Mandatory security and correctness
- Authentication: strong password hashing, rate limits, phishing-resistant MFA for privileged users where supported, recovery controls, session rotation, expiry, revocation and step-up for high-risk actions.
- Authorization: explicit RBAC + relationship/state checks, IDOR and mass-assignment defenses, cross-tenant and cross-branch negative tests; evaluate PostgreSQL RLS only after accepted ADR and role/context review.
- Clinical concurrency: transactions, version preconditions, locks when needed, idempotency keys and audited state machines for approval, report amendment, specimen custody, billing and critical-value escalation. Browser cancellation never implies rollback.
- Data security: TLS, managed secrets, encrypted storage and backups, key rotation, private reports, minimal-disclosure QR, PHI-safe telemetry, least-privilege access and retention/residency approval.
- Supply chain: lockfiles, dependency and secret scans, SAST, build provenance, restricted CI permissions, review of updates and reproducible builds.
- Audit/recovery: immutable or tamper-evident clinical audit design, restore drills with measured RTO/RPO, incident runbooks, and independent clinical reconciliation after downtime.

## P1 — Fast user experience and API behavior
- Tenant-scoped composite indexes based on query plans, covering indexes where beneficial, N+1 prevention, deterministic cursor pagination, query budgets and slow-query monitoring.
- TanStack Query proposed for deduplication, scoped caching and invalidation, background refresh and safe retries; fetch + AbortController for cancellation; debounced search, request priorities and concurrency caps.
- Route lazy loading, Suspense and accurate skeletons, virtualized accessible tables, low-bandwidth/Android testing, Arabic RTL and English LTR, reduced-motion and explicit stale/error/offline states.
- Redis only for approved non-authoritative cache, with tenant+branch+authorization+version-aware keys and cache eviction on logout, role change, tenant switch and revocation.
- Worker isolation for report generation, device ingestion, notifications and critical alerts; transactional outbox, idempotent consumers, bounded retry/backoff, dead letters, backpressure and per-tenant fairness.

## P1 — Observability and reliability
- Instrument API/SQL/queue and frontend with OpenTelemetry-compatible traces, metrics and correlated request IDs, ensuring PHI redaction and bounded retention.
- Monitor p50/p95/p99, error rates, saturation, slow queries, deadlocks, queue age, critical alert acknowledgements, analyzer message failures, report delivery and audit integrity.
- Introduce bounded timeouts, bulkheads/circuit breakers around external services, rate limiting and fair-use quotas. Ensure critical work cannot be starved by analytics.
- Enforce continuous unit/integration/API/E2E/accessibility/security/load/soak/recovery tests as each subsystem becomes executable.

## P2 — Only after evidence
- Read replicas for authorized read-only workloads, with lag-aware freshness; never use replicas for authoritative clinical transitions.
- Table partitioning or archival based on actual table size, maintenance cost and measured query behavior.
- Reporting projections or dedicated analytics storage that never changes the authoritative clinical write model.
- CDN only for public/static frontend assets, not protected reports or PHI.
- Kubernetes, Kafka, microservices and multi-region active-active clinical writes remain deferred until measurable requirements justify them.

## Proposed performance objectives (not measured)
| Metric | Proposed objective | Measurement caveat |
|---|---|---|
| Simple/cached API read p95 | <= 100 ms | Only explicitly defined endpoints, warm cache, representative load |
| Normal API read p95 | <= 200 ms | Defined workload and concurrency |
| API write p95 | <= 400 ms | Include transactional durability |
| Search p95 | <= 300 ms | Defined filters and dataset |
| Largest Contentful Paint p75 | <= 2.5 s | Field/representative mobile conditions |
| Interaction to Next Paint p75 | <= 200 ms | Field/representative device conditions |
| Availability | >= 99.95% | Exclusions, observation period and incident definition required |
| Cross-tenant/unauthorized clinical transitions | 0 accepted in defined attack suite | No claim of universal security |

## Mandatory test catalog
| ID | Test | Gate |
|---|---|---|
| HARD-SEC-01 | Privileged MFA, revocation, session rotation and step-up | P0 |
| HARD-SEC-02 | Tenant/branch IDOR and mass-assignment attack suite | P0 |
| HARD-SEC-03 | Report URL/QR access, object storage and PHI-safe logs | P0 |
| HARD-SEC-04 | Concurrent approvals, amendments and idempotent retries | P0 |
| HARD-SEC-05 | Dependency/secret/SAST scans and CI permission review | P0 |
| HARD-REL-01 | Encrypted backup restore and timed RTO/RPO drill | P0 |
| HARD-PERF-01 | Indexed worklist/search EXPLAIN and write overhead | P1 |
| HARD-PERF-02 | API p95/p99, concurrency and tenant noisy-neighbor | P1 |
| HARD-UI-01 | LCP/INP, lazy chunks, skeletons and accessible virtualization | P1 |
| HARD-REQ-01 | Dedup/cancel/timeout/retry/429/cache isolation | P1 |
| HARD-OPS-01 | Queue isolation, critical alerts, dead-letter and outage | P1 |
| HARD-OPS-02 | PHI-safe traces, metrics, error budgets and alerts | P1 |
| HARD-SCALE-01 | Replica lag, partitioning and reporting projections if adopted | P2 |

## Implementation milestones and status
- S0: approve accountable owners, tenant/database ADR, clinical policies, privacy and recovery requirements.
- M0: introduce CI scanning, frontend performance foundation, API instrumentation, database profiling, container health checks.
- M1: implement tenant-scoped auth, MFA, cache separation, revocation and attack tests.
- M2–M5: implement clinical transaction safety, indexing, pagination, worker isolation and device reliability.
- M6–M7: prove mobile/accessibility, load, recovery and independent release sign-offs.
**Current evidence:** All HARD-* application test cases are NOT RUN until their executable implementations and artifacts exist. Documentation merge does not count as deployment or verification.
