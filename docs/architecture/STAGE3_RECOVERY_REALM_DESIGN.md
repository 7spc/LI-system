# Stage 3 E2b — recovery realm binding (proposed; approval pending)
Baseline 54cbc0f9f04202742223b034783fcc2b20a0109b; ADR 0004 BR-001/002, BR-025–028; S0-02 and SEC-T04. Owner: IAM/security. This design does not activate or implement a new recovery path.

## Existing boundary
The current broker uses password_reset_tokens keyed by email, 30-minute expiry and 60-second issuance throttle. Encrypted asynchronous recovery requests are processed in bounded batches with SKIP LOCKED and five attempts. E2a checks active status under a user lock, preserves confirmed MFA, clears unfinished enrollment, increments security_version and revokes sessions on successful redemption. The current generic reset URL and legacy queue have no realm binding.

## Proposed contract
- Keep one identity per user; no duplicate privileged credentials or publicly discoverable platform links. Server-selected organization and platform recovery endpoints, identical generic accepted responses for unknown/ineligible accounts, shared account/IP abuse budgets across realms. Client-supplied realm or role never selects authority.
- Persist realm and immutable user ID, issuance security_version and expiry with every new token using a reviewed additive schema; reuse Laravel's maintained token hashing and validation where feasible, do not invent cryptography. Bind redemption to user, exact server realm, active status, security_version and current platform grant eligibility under the user transaction lock. A realm change must invalidate outstanding tokens even if a role is later restored; all grant/revoke workflows must share the version/locking invariant before activation.
- Queue realm is server-assigned and authenticated at rest; asynchronous worker rechecks current identity eligibility before issuance and sends fixed trusted-origin realm-specific fragment URL. No email/OTP/token in logs, URLs sent to server, audit or analytics. Unknown/retired/suspended accounts do not receive reset messages. Preserve generic responses. No session or role grant from reset; confirmed MFA remains required.
- Keep at-least-once delivery explicit. Bound queue age, retries, worker batch, mail transport timeout, and issuance contention; design retry semantics so successful deliveries are not silently invalidated by an unrelated retry. Measure lock/queue latency; no network call under a user lock without reviewed bounded behavior. Redacted audit on successful redemption and aggregate abuse/delivery outcomes; review retention and access.
- Full loss of MFA/recovery codes is a separate operator recovery policy, requiring independently verified identity and designated approval; no automatic MFA removal or bootstrap reuse. Do not lock out existing operators without rehearsed replacement.

## Cutover and rollback
Add schema and compatible code first with flag off; exercise migration/rollback on representative synthetic data. Coordinate all HTTP and worker instances; pause old issuance and drain or explicitly expire legacy requests/tokens with approved notice and tested re-request path. Existing shared recovery remains available before cutover. Once realm mode is enabled, legacy unbound tokens must not become valid scoped tokens; no fallback accepting them. On rollback stop scoped issuance, invalidate scoped tokens before restoring legacy behavior, preserve account/session security version and audit history. Exact queue drain, token invalidation and maintenance timing require owner/security approval. No destructive migration or production action authorized here.

## Acceptance and gates
Test both realms and wrong-realm token redemption, unknown/inactive/revoked account, role grant/revoke/restore after issuance, version/email change, token replay/expiry, concurrent redemption and issuance, worker retries and mail failures, legacy queue/token cutover and rollback, generic response/CSRF/rate limits, MFA preservation and session revocation. Real PostgreSQL, browser, SMTP staging, threat review, code-owner and S0 approval required. No new code, routes, grants, migrations or dependencies in this increment. Tests NOT RUN; CI budget previously reported exhausted. Implementation blocked on approved token lifecycle, operator recovery policy and coordinated cutover plan.

## Product decision — 2026-11-25
Owner approved 30-minute single-use realm-specific recovery tokens; verified email, revocation on role changes, session invalidation, MFA preservation and independently verified full-factor-loss recovery. Independent S0/security approval and operational cutover remain mandatory. E2c1 adds inactive storage only; see STAGE3_RECOVERY_SCHEMA_IMPACT.md.

E2c2a implements a testing-only token primitive; see STAGE3_RECOVERY_SERVICE_IMPACT.md. Role/status/email writer version invariants and cutover remain unimplemented; no runtime activation.

E2c3a adds a test-only API and isolated encrypted request queue. See STAGE3_RECOVERY_API_IMPACT.md. Worker, mail, retry and cutover remain pending.

H5a adds fail-closed enrollment and proposes independent designated verifier/approver policy; see STAGE3_H5_FULL_FACTOR_RECOVERY_DESIGN.md. Details pending approval, no MFA clearing mechanism.
