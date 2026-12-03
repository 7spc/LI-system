# H4a — persistent recovery mode and epoch rehearsal
Baseline 1b43c00e48b06dfe53f65389d286102372f9f5cc; ADR 0004 BR-001/002, BR-025–028, SEC-T04; S0-02/06 open.

## Changes
Add a private singleton PostgreSQL recovery_mode_state (legacy, epoch 1 initially), with a trigger permitting only a mode change accompanied by exactly one epoch increment and rejecting ordinary DELETE/TRUNCATE. No recovery data is migrated. No new runtime grants; the existing runtime grant script and effective boundary explicitly deny access. Add RecoveryModeFence synthetic-only service, requiring pilot, separate explicit default-off transition and fence flags, and li_test. Shared state lock encloses DB-only callback; exclusive state lock serializes compare-and-swap transition with existing atomic both-store invalidation and audit. Lock ordering: state before queue/user/token tables. Old mode+epoch rejected even when mode later returns to legacy. Expected snapshot must originate from trusted process startup, not HTTP clients. No network while holding a state lock.

## Scope / blockers
This is a rehearsal primitive, not yet a production fence. Existing HTTP endpoints, legacy broker, scoped token service, delivery workers and old invalidate primitive do not automatically participate; H4b must address integration, stale process restart, mode/epoch binding for all persisted work and legacy broker generation. No production role/config wiring, no new routes, no production access. Prior binaries and direct owner DDL can bypass the fence; externally quiesce all processes including mail. Restored backups require reviewed re-invalidation/epoch handling. Database name alone does not prove synthetic data; only disposable test harness with synthetic accounts permitted. Existing both-store deletion may be expensive; this is not a scalable production invalidation design. Full factor loss and approvals remain blocked.

## Verification
Three tests: no runtime ACL, explicit opt-in, cutover/rollback stale snapshot and token invalidation with outer rollback. Add multi-connection shared/exclusive timeout and audit failure tests during H4b. NOT RUN: migrations, grant script, PHPUnit, lint, PHPStan, browser, security scans, concurrency/performance. Independent review NOT VERIFIED. No database operations, production activation, merge or deployment. Source revert before migration only; after migration use reviewed forward recovery and never decrement epoch.

H4b1 wires opted-in scoped HTTP/token/worker DB operations; see STAGE3_H4_FENCE_INTEGRATION.md. Legacy writes blocked during rehearsal, not yet generation-bound. No production enforcement; NOT RUN.

H4c1 adds contention and audit-failure rollback regression methods; see STAGE3_H4_TRANSITION_REGRESSIONS.md. NOT RUN.
