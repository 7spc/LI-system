# Scalability Strategy — Evidence-based design
**Status:** Proposed, not benchmarked. **Scope:** Multi-tenant LIS first; future healthcare modules separately gated.

## Baseline architecture
Start with Laravel modular monolith, stateless HTTP replicas behind a load balancer, MySQL as authoritative transactional store, Redis for bounded queues/cache/rate limiting, private report storage and a transactional outbox. Independently scale web workers, queue consumers, and read-only workloads. Do not assume microservices are required to serve millions of registered users.

## Workload model before sizing
Measure registered users, DAU/MAU, actual concurrent sessions, peak RPS by endpoint, p50/p95/p99 latency, request payload sizes, branch and tenant distribution, DB transactions/sec, connection utilization, event ingestion, report generation rate, object storage growth, and failure-domain load. Distinguish 10M registered users from simultaneous active users. Capacity and SLO targets in existing documents are **provisional** until validated.

## Growth sequence
1. Profile queries and enforce indexes, pagination, query budgets and connection pooling.
2. Separate interactive API resources from analyzer ingestion, PDF generation and notification workers; bound queues, retries and memory.
3. Use cache-aside only for approved non-authoritative data with explicit invalidation and tenant-aware keys.
4. Add read replicas for tolerably stale, non-clinical read paths after replication-lag monitoring and consistency contracts.
5. Consider partitioning/sharding only with demonstrated data volume and query distribution; maintain tenant integrity and restore feasibility.
6. Consider CQRS projections for search/analytics and microservice extraction only after operational and performance evidence shows a net benefit.

## Clinical consistency constraints
Orders, specimen custody, results, approvals, amendments and audit state transitions require authoritative transaction boundaries and documented concurrency controls. Never use a stale projection to authorize or finalize a clinical action. Multi-region active-active clinical writes are deferred pending conflict-resolution and clinical safety approval.

## Required tests
Load, stress, spike, soak, tenant noisy-neighbor, queue saturation, DB failover, cache outage, replica lag and restore drills. Record environment, datasets, concurrency, throughput, errors, latency distributions and bottlenecks. No capacity claims without reproducible results.
