# Event Processing and Distributed Consistency
**Status:** Design specification, not implemented.

## First release pattern
Use MySQL transactions for authoritative LIS state. In the same transaction write an outbox event with immutable event ID, tenant ID, aggregate ID, aggregate version, schema version, correlation ID and minimal PHI-safe payload. Commit once; a separate bounded publisher sends events to the queue. This avoids application-level dual writes, but does **not** guarantee zero data loss.

## Delivery semantics
Assume at-least-once delivery. Consumers must be idempotent via a durable inbox/processed-event key scoped to consumer and event ID, with atomic business updates. Do not rely on Redis-only deduplication for irreversible clinical operations. Validate event schema and authorization context; never trust tenant identifiers from external messages without authenticated binding.

## Failure behavior
Exponential backoff with jitter, bounded retries, poison-message quarantine, dead-letter storage, redrive approval, retention, monitoring and operational runbooks. Preserve per-aggregate ordering where required using aggregate version and concurrency checks; do not claim global ordering. Track outbox backlog age, publish failures, duplicate delivery, consumer lag and DLQ counts.

## Clinical boundaries
Do not use sagas to simulate rollback of released results or signed clinical decisions. A correction is an auditable compensating *business event* or formal amendment, not deletion of history. Use asynchronous events for notifications, analytics, search and other downstream tasks; final approval remains strongly consistent.

## Broker roadmap
Start with supported Redis-backed workers and database outbox. Kafka/CDC/Debezium require a documented workload threshold, ops ownership, integration tests, replay strategy and cost review. CQRS may be logical within a single database; separate stores are optional.

## Verification checklist
Atomic commit/outbox tests; crash between commit and publish; duplicate/reordered events; concurrent consumers; retries; tenant isolation; poison events; replay; redaction; disaster recovery.
