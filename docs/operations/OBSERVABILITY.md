# Observability and Operational Resilience
**Status:** Proposed; dashboards, alerts and collectors not deployed.

## Instrumentation
Use OpenTelemetry-compatible tracing, metrics and structured logs for API requests, database calls, queues, outbox publishing, analyzer ingestion and PDF generation. Carry trace/correlation IDs across asynchronous boundaries. Scrub PHI, credentials, tokens, request bodies and sensitive resource identifiers before export. Apply sampling and cardinality limits.

## Core service indicators
Request throughput, p50/p95/p99 latency, error rate, availability, DB saturation/locks/replica lag, queue age and depth, outbox age, event delivery errors, DLQ counts, cache hit/miss, worker memory/CPU, report latency, and authorization denials. Define SLOs and error budgets with owners after measurement; existing targets are provisional.

## Tooling choices
OpenTelemetry Collector, Prometheus, Grafana, Tempo and Loki are candidate components, not required to deploy all at once. Start with actionable health checks, structured redacted logs, traces, metrics and alerts. Add backends only when supported by operational capacity.

## Resilience
Bound request timeouts and retries, apply jitter, concurrency limits, per-tenant fairness, queue backpressure, circuit breakers for unstable external dependencies and separate worker pools for critical clinical tasks. Dead-letter events require secure review and controlled redrive.

## Operational exercises
Simulate cache outage, database slowness, queue backlog, external analyzer failure, report service failure and network partition. Measure detection time, response time, data integrity and recovery. No active-active/zero-downtime guarantees without tests.
