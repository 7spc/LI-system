# H3a — scoped recovery expiry, bounded cleanup and lease reliability
Baseline d759f79bf5003316b05f7f8e05ee63b30d360e0e; ADR 0004 BR-001/002, BR-025–028, SEC-T04; S0-02/06 remain open.

## Changes
- Pass request expiry to token issuance and reject elapsed deadline after user lock and token hashing. Check token expiry after verification/password hashing and before credential mutation. Existing token lifetime remains 30 minutes from issuance; no change to the approved product policy.
- Claim skips up to ten malformed, stale or expired ready rows in separate transactions per call. Starts lease after token validation, rechecks expiry after potentially blocking validation. Dispatch rechecks lease and request expiry after current-token check. Finish ignores expired leases/requests even if no successor claimed. No network under locks.
- Add bounded expiry-only token cleanup using existing expiry index, composite identity/realm keys, ordered selection and FOR UPDATE SKIP LOCKED, separate from queue cleanup. Max 100 per store per call. No user locks after token rows. Existing stale but unexpired tokens remain unusable by version/generation checks, expire naturally. No new grants, schema or dependencies.
- Add three integration tests for malformed-row bypass/expired acknowledgement, bounded expiry cleanup, and expired request deadline. Repair existing expiry regression to match current recovery_generation, so expiry itself is tested.

## Limits and rollback
Still test-only with array mail transport. Ten invalid rows can end a claim batch; subsequent scheduled invocation needed; at-least-once delivery and residual race after last check remain. Application clock must be synchronized across instances; expiry is evaluated at validation/write boundary, not a guarantee of precise commit-time expiry. No real SMTP, supervisor, production roles, narrow token-bound transaction interface or legacy broker cutover. H3b should add actual competing-worker/crash and mail-failure regression coverage. Existing synthetic owner fixtures must not be used by runtime. Cleanup deletes expired records only, not audit history; no cleanup executed. Source rollback before release only; no data migration. NOT RUN: PHPUnit, PostgreSQL SQL/migrations, lint, PHPStan, browser, scans, concurrency/performance. Independent review NOT VERIFIED; no merge or deployment.

H3b adds overlapping-transaction and synthetic mail failure regressions; see STAGE3_H3_CONCURRENCY_FAILURE.md. NOT RUN, real crash/failover and SMTP pending.
