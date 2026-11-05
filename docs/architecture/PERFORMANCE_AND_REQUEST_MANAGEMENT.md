# LI-system — Performance, loading UX and request-management standard
**Status:** Proposed implementation specification; no application performance claims. **Date:** 2026-11-06.
**Scope:** Laravel API, React/TypeScript client, SQL database, Redis, workers and clinical workflows.

## 1. Database and query performance
- Design indexes from measured tenant-scoped query patterns. Typical candidates: `(tenant_id, branch_id, status, created_at, id)` for worklists, tenant-scoped identifier lookup digests, specimen barcode uniqueness, and outbox publisher scans. Verify column order, selectivity, FK enforcement and actual engine before migrations.
- Every list endpoint must have bounded page sizes and deterministic cursor pagination (stable sort with ID tie-breaker); avoid unrestricted OFFSET scans on large datasets.
- Prevent N+1 queries with deliberate eager loading and projections; cap selected columns and request payloads. Protect clinical data from unbounded exports.
- Inspect `EXPLAIN`/`EXPLAIN ANALYZE`, slow-query logs, query counts, row scans, index hit behavior, write amplification and deadlock rates with representative synthetic data. Add indexes only when the benefit exceeds write/storage costs.
- Use scoped composite foreign keys and constraints where applicable. Do not index raw sensitive patient identifiers; use reviewed lookup digest designs and encryption.
- Use Redis only for non-authoritative cacheable data; tenant+branch+permissions+version must be considered in cache keys and invalidation. Never authorize clinical approvals from cached state.

## 2. Frontend loading and rendering
- React route-level `lazy()` and `Suspense` for large screens; split heavy reporting/chart modules. Defer non-visible images, previews and report assets.
- Skeleton layouts should match the final geometry to reduce layout shift. Distinguish skeleton/loading, empty, error, stale, offline and success states. Use accessible busy status; respect reduced-motion preferences.
- Virtualize large worklists and long tables; retain keyboard navigation, screen reader semantics and stable row keys. Prefer server-side filtering/sorting and cursor pagination.
- Prefetch only likely next screens and non-sensitive read-only data. Avoid prefetching patient PHI to unauthorized clients. Support Arabic RTL and English LTR, low-bandwidth/mobile screens and A4 print.
- Measure Web Vitals, route JS size, hydration/render cost, accessibility, long tasks and time to usable clinical interaction on representative devices.

## 3. Request orchestration
- Proposed client: TanStack Query for server-state, deduplication, cache freshness, background refetch, retries and invalidation; fetch + AbortController for transport; a typed API client generated from approved OpenAPI contracts. Version/pin dependencies at M0.
- Independent dashboard GETs may run concurrently and render independently. Prioritize critical visible requests; defer secondary analytics. Deduplicate identical in-flight queries and limit aggregate concurrency to protect API and browsers.
- Debounce search typing; cancel obsolete in-flight requests on changed search/route. Use stable query keys including tenant/branch, user authorization context, filters, sort, pagination and resource version; clear scoped caches on logout, tenant switch, permission change and session revocation.
- Apply bounded timeouts and jittered exponential backoff to safe transient failures; honor `Retry-After` and 429. Do not automatically retry non-idempotent mutations. A mutation may retry only when server-enforced idempotency and request digest rules guarantee safe replay.
- Never use `Promise.all` to impose unsafe concurrency on dependent clinical writes. Sequence approvals, amendments, custody changes and payment operations under server-side state machines, optimistic versions/locks and database transactions.
- Use explicit stale-state indicators for clinical views; refetch authoritative state immediately before and after protected transitions. Background refetch does not authorize an action.
- Distinguish client cancellation from server-side rollback: aborting a browser request does not guarantee that a submitted mutation was not committed. Recover using idempotency key/status lookup.

## 4. Backend request and workload management
- Request/trace IDs, strict schema validation, bounded payload sizes, rate limits by actor/tenant/IP where appropriate, structured 409/422/429 errors and safe timeouts.
- Server-side concurrency control for shared resources; database transaction boundaries for clinical writes, idempotency keys for retryable operations and deduplicated outbox consumers.
- Separate worker queues and capacity budgets for reports, device ingestion, notifications and critical escalation. Alert on queue lag, retries and dead letters. Avoid unbounded fan-out.
- Use backpressure and fair-use controls so a large tenant cannot starve others. Do not allow aggressive frontend parallelism to bypass API quotas.

## 5. Performance verification and acceptance
| Test ID | Scenario | Evidence required |
|---|---|---|
| PERF-REQ-01 | Dashboard parallel GETs with one slow/failed section | Other sections render; no global stall |
| PERF-REQ-02 | Duplicate identical GETs from multiple components | One network request where caching permits |
| PERF-REQ-03 | Rapid patient search and navigation | Obsolete requests canceled; no stale response overwrites |
| PERF-REQ-04 | Tenant/role switch | No previous tenant/role cache disclosure |
| PERF-REQ-05 | Retry/timeout/429 | Bounded retries, backoff, no duplicate unsafe writes |
| PERF-REQ-06 | Duplicate order creation | Idempotency prevents duplicate persisted orders |
| PERF-REQ-07 | Concurrent clinical approval | Exactly one valid transition; conflict detected and audited |
| PERF-DB-01 | Patient/order worklists on realistic data | Query plan, indexes, p95, scanned rows and query counts recorded |
| PERF-DB-02 | Inserts/updates with added indexes | Write throughput, contention and storage costs measured |
| PERF-UI-01 | Skeleton, empty/error/stale states | Accessibility, layout shift and responsive screenshots |
| PERF-UI-02 | Route lazy loading and large worklists | Bundle sizes, Web Vitals and virtualization correctness |
| PERF-LOAD-01 | Peak concurrency, slow dependencies and noisy tenants | p95/p99, error rate, CPU, DB and queue metrics |

## 6. Milestone ownership and status
- **M0:** Pin TanStack Query after architecture review, typed fetch client, React Suspense boundaries, initial skeleton components, request cancellation, CI component tests, baseline query profiling.
- **M1:** Tenant-scoped query keys, auth cache invalidation, session expiry handling, request rate limits, database indexes and isolation negative tests.
- **M2–M5:** Worklist pagination, indexing based on actual plans, concurrency/idempotency, critical-state freshness and queue fairness.
- **M6–M7:** Cross-browser/mobile/RTL, realistic load/soak and recovery, Web Vitals and accessibility audits.
- **Evidence status:** NOT RUN for application tests; repository documentation alone does not prove performance.

## 7. Decision caveats
The proposed libraries are not yet installed; PostgreSQL versus MySQL remains subject to accepted ADR. The 10M registered/100k concurrent/10TB planning targets and provisional p95 SLOs require representative benchmarks, not estimates.
