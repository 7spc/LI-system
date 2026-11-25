# Stage 3 E2a — shared recovery eligibility hardening
Baseline 16938305a4144db2a3923dc3d9cc2c18b221d0c8. ADR 0004 BR-001/002, BR-025–028; SEC-T04. Owner: IAM recovery.

## Feature impact
- Existing controller, Laravel password broker (30-minute expiry, 60-second issuance throttle), asynchronous encrypted-email queue, active-only delivery worker, user model, IAM migrations, realm rules, routes, tests, project map and S0/quality constraints inspected during E2 review. Reuse the broker and current transaction; no new dependencies, endpoints, schema, permissions or RLS changes.
- Existing redemption locks the user but does not check status. A token issued before suspension can otherwise still change credentials. Reject nonexistent or inactive users under the existing row lock; keep generic invalid/expired response. Match worker eligibility. Clear unfinished MFA enrollment on successful reset, preserve confirmed factor and recovery codes, security-version increment, session deletion and audit within transaction.
- No new client input or output, no additional user lookup beyond the existing lock/broker lookup, no new network call or retry. Existing session revocation and single-use token behavior retained; role and status checks remain authoritative on subsequent login. No PHI or secrets in audit.
- Tests: suspended identity with valid token denied and unchanged; active platform reset preserves confirmed MFA, clears unfinished enrollment, increments version, ordinary login denied, platform login requires MFA and dashboard denied before MFA. Existing concurrency, replay, uniform-response and session tests retained. No execution evidence yet.

## Remaining policy gate
Shared recovery is deliberately retained in E2a, including legacy reset links. A reset does not grant a session or change realm, MFA or role. Separate recovery request/issuance/redemption realms, token binding across role changes, pending queue and legacy token cutover, privileged full-factor-loss recovery and rollback behavior need a reviewed design before implementation/activation. Do not disable existing operator recovery without an approved replacement. Realm and public login remain off. No production changes.

## Verification and rollback
PHPUnit, PHPStan, lint, browser, security and performance checks NOT RUN (reported CI budget exhaustion); independent security/S0 review and branch protection verification pending. Revert code commit to roll back (reintroduces inactive-reset eligibility and pending-enrollment risks); no migration. Required checks and approvals remain merge/release blockers.

E2b proposed design: see STAGE3_RECOVERY_REALM_DESIGN.md. No implementation or approval implied.
