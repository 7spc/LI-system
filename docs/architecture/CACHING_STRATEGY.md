# Caching Strategy and Stampede Mitigation
**Status:** Draft; no cache performance tests performed.

## Principles
Cache-aside for public catalogs and non-authoritative, carefully authorized read models. Keys must encode environment, schema version, tenant, branch/permission scope where applicable and resource identity. Never reuse shared cache entries across tenant or privilege boundaries. Do not cache credentials, session tokens, unencrypted PHI, signed clinical decisions or final authorization outcomes without explicit security design and expiry/invalidation proofs.

## Correctness
Define ownership, TTL, invalidation triggers, stale-data allowance and outage behavior per cache entry. Authoritative clinical reads and writes must bypass stale cache when correctness requires current state. Prevent leakage via logs, key names, traces and cache diagnostics.

## Stampede protection
Apply TTL jitter, request coalescing/single-flight, bounded regeneration, distributed locks with expiry and fencing where necessary, and stale-while-revalidate **only** for approved non-clinical data. Probabilistic early expiration (XFetch) is an optional measured optimization, not a guarantee. Reject unbounded cache misses that overwhelm MySQL. Negative caching needs strict TTL and tenant-safe semantics.

## Testing
Concurrent key expiry, lock crash, cache outage, stale authorization, tenant collisions, eviction storms, database overload and recovery. Capture cache hit ratio, miss cost, regeneration concurrency, p95/p99, memory and error rates.
