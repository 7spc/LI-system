# Threat Model — Initial draft

**Status:** Incomplete; security review required before implementing sensitive workflows.

## Assets and trust boundaries
Protected health information, credentials, clinical results, approval history, billing data, analyzer messages, private report files, tenant configuration, audit records. Boundaries: browser/mobile/desktop to API; API to database/queue/storage; lab devices to ingestion; organization to organization; operator to tenant.

## Primary threats and required mitigations
| Threat | Required control / validation |
|---|---|
| Cross-tenant IDOR | Mandatory server-side scoped authorization, adversarial integration tests |
| Mass assignment | Explicit allowlists and validated DTOs |
| Session theft / brute force | Secure cookies, rotation, MFA policy, rate limits and audit |
| Injection / unsafe files | Prepared queries, strict validation, safe upload parsing and isolation |
| Clinical result tampering | State machine, dual controls where appropriate, immutable version/audit trail |
| Analyzer message spoofing | Device identity, quarantine, integrity checks, replay defense |
| Notification leakage | Minimum necessary content and recipient verification |
| Event replay / duplication | Transactional outbox and idempotent consumers |
| Secrets disclosure | Secret manager, redacted logs, CI secret scans |
| Backup compromise | Encryption, restricted access, restore drills |

## Required follow-up
Assign owners, assess likelihood/impact, record residual risks, test negative cases, and obtain security/clinical approval before launch. No penetration test has been run.

## Stage 3 public landing integration — review pending
- Public GET / renders fixed local content only; no request input is interpolated, no credential fields, external URLs, scripts, registration, uploads, privileged navigation or PHI. No new authorization grant, database query in the view, session policy, or API contract. Existing Laravel web middleware (including SafeRuntime, sessions and security headers) remains intact.
- Risks: route/asset conflicts, accidental public privileged links, activation of account controls before realm review, markup drift, resource load on the existing web stack. Mitigations: explicit root route, local fixed stylesheet, source parity regression, disabled controls, HTTP/browser negative assertions, existing CSP/no-store. Verify cache/session/DB overhead and responsive behavior before public rollout. Existing account recovery and privileged route review remain separate gates. Residual security and performance risk not yet independently reviewed.

## Account form transport (E1)
Native default GET can leak credentials/OTP into URL if JS fails. Explicit POST, fixed local actions, CSRF fields, disabled-by-default controls and no-JS notice reduce this risk; server-side authentication and authorization unchanged. Manual POST and partial JS failures still rely on server controls. No-JS/browser and HTTP markup regressions pending; independent review required.

## E2a recovery eligibility
A reset token issued before account suspension must not mutate credentials while inactive. Check active status under existing user lock and broker lookup; generic failure, no session grant, preserve confirmed MFA and clear unfinished enrollment. Shared broker and legacy link/queue cutover remain residual design risks; independent review and regression execution pending.

## E2b proposed recovery realm boundary
Threats include wrong-realm redemption, stale grant/version, queue replay, public account enumeration, old-token fallback and operator lockout. Proposed controls and cutover/rollback tests are recorded in docs/architecture/STAGE3_RECOVERY_REALM_DESIGN.md. Not implemented or verified.

## E2c1 inactive recovery storage
New global IAM table is not exposed to runtime by explicit grants; user/realm uniqueness, FK, positive version and 30-minute maximum validity constraints. Hash-only storage is a future application invariant, not proven by SQL. No issuance or redemption. Verify restricted role privileges, migration locks and lifecycle invariants before activation.

## E2c2a scoped recovery primitive
User-first locking, current realm/version and expiry checks, hashed token, transactional deletion/session invalidation and audit are implemented in a test-only service. Lifecycle writers may not yet increment version for all identity changes; historical grant restore remains a blocker. No runtime grants or public exposure. Independent review pending.

## E2c2b lifecycle invalidation
Separate monotonic generation prevents scoped token resurrection after normal account or platform grant state restoration. Database owner bypass/TRUNCATE and lock-order contention are residual operational risks; migration and regression checks NOT RUN. Existing shared broker is not covered.

## E2c3a test-only recovery API
Separate encrypted request queue prevents legacy worker consuming scoped requests. Server chooses realm, generic accepted response, existing CSRF/shared throttles, test-only controller gate. No mail delivery; queue abuse/expiry cleanup, retry/cutover and independent review remain pending. Runtime grants unchanged.

## E2c3b synthetic recovery delivery
Atomic encrypted delivery persists the same token across retries; lease fencing rejects stale acknowledgments; eligibility rechecked before claim. At-least-once duplicates and account change between claim and delivery remain residual risks. Test-only array transport; no external send. Real SMTP, lifecycle race, cleanup, secret retention and independent review pending.

## E2d browser recovery boundary
Test-only pages use fixed same-realm POST, fresh CSRF, no token DOM field/storage, fragment/query scrub, no redirect, no external assets and pagehide secret cleanup. Browser behavior, BFCache and leakage tests not executed. Legacy paths unchanged; no activation.

## E3a synthetic cutover
Pilot-only gate prevents legacy recovery fallback while scoped recovery is enabled; legacy rows retained and may resume on pilot disable. Production rollout requires approved invalidation/drain, coordinated worker quiescence, operator recovery, restricted grants and tested rollback. No production activation.

## E3b synthetic transition
Test-only transition primitive invalidates both recovery token stores and queues in one transaction under table locks. Requires explicit synthetic opt-in and li_test database; no public/CLI entry point. Process quiescence is caller responsibility; production stale-worker fencing, reviewed retention and recovery remain unresolved. NOT RUN.

## E3c integration review
Malformed limiter keys normalized safely; worker rechecks durable claim before synthetic dispatch; residual post-check race remains. Platform recovery-code acknowledgment is UI-only, not an auth boundary. Independent security and real staging validation remain pending.

## H1a
Platform role history retained and role/status changes advance session/native security version; stale sessions cannot match restored identities under normal DML. Historical deleted assignments and owner DDL bypass remain risks. Middleware re-reads current identity; sensitive operations still require transactional locks. NOT RUN; privileges and independent review pending.

## H1b
Credential restoration cannot restore an old session under normal DML; MFA enrollment bound to initiating session ciphertext digest; confirmed enrollment updates exact version. Password rehash invalidates old sessions conservatively. Legacy unbound recovery and owner DDL remain residual risks. NOT RUN.

## H2a
Restrict direct runtime writes of account status/email/verification and recovery generation, using column allowlists. Authentication column writes and broad SELECT still trusted; inherited privileges and compromised runtime risk remain. Scoped tables remain inaccessible to normal runtime. NOT RUN.

## H2b
Production runtime now checks effective role membership/attributes, public ownership/CREATE, selected table/column ACLs and tenant FORCE RLS flags on current connection. Failed check denies protected request. Catalog checks do not prove policies, all ACLs or concurrent DDL safety. NOT RUN; no recovery role enabled.

## H2c1
Synthetic workload ACL fixture splits intake, issuer/worker and redemption; no production login or grants. Direct token insertion/password update are trusted capabilities, not proof of valid recovery. Narrow atomic interfaces, key custody, owner audit and effective permissions remain blockers. NOT RUN.

## H2c2
Bootstrap cannot reopen after revocation of every platform assignment. Synthetic role lifecycle requires explicit opt-in, owner li_test, current enrolled actor and existing target history; atomic audit/session invalidation. External operator proof and arbitrary owner DML bypass remain unresolved. NOT RUN.

## H3a
Recheck recovery deadlines after costly validation, reject expired lease acknowledgements, bounded discard of invalid ready rows and expiry-only token cleanup. Residual send race, clock skew and at-least-once semantics remain. Test only, NOT RUN.

## H3b
Two-connection synthetic regression models lock contention and rollback; mail failure regression models bounded same-token retry. No real process-kill or ambiguous external delivery guarantee. NOT RUN; actual SMTP, fencing and workload isolation remain blocked.

## H4a
Private recovery mode/epoch and test-only fence model rejection of stale process snapshots across cutover and rollback. Existing endpoints/workers do not participate yet; old binaries, owner DDL and external send remain bypass/race risks. NOT RUN; no runtime grant.

## H4b1
Scoped opted-in test operations check explicit epoch under shared state lock; stale HTTP requests return generic 503 and old worker dispatch check rejects. Legacy fallback blocked during rehearsal. Unopted processes, old binaries, owner SQL and post-check mail race remain. NOT RUN.

## H4b2
Legacy HTTP redemption requires token identity/version/generation matching under user/token locks; pre-migration unbound tokens rejected. Existing broker hashing/expiry retained. Runtime token binding/expiry rewrite restricted; compromised runtime, old binaries and delayed legacy queue remain risks. NOT RUN.

## H4c1
Synthetic transition regressions cover held shared lock and audit failure rollback; no real deployment or mail evidence. Corrected unapplied legacy binding trigger syntax. Legacy queue remains unbound. NOT RUN.

## H4c2
Legacy queue now binds encrypted identity snapshot and bounded age, durable broker token preparation, lease acknowledgement and retry. No network under normal CLI preparation transaction. Residual timing/dispatch races, mixed binaries and runtime credential risk remain. NOT RUN.

## H5a
Password-only enrollment cannot overwrite remaining confirmed factor metadata; privileged guard denies absent secret. Proposed independent designated recovery authorities, no bootstrap fallback; actual full-factor recovery not implemented. NOT RUN.

## H5b
Inactive recovery case/decision storage enforces structural separation, ordering, expiry and immutable history. Records do not prove actor authority or fresh MFA; no factor mutation. Owner/DDL bypass, policy, retention, concurrency and central audit linkage remain unresolved. NOT RUN.

## H6a
Internal contract distinguishes test-only scoped recovery from production; no full-factor recovery execution endpoint. Static parity is not runtime conformance. NOT RUN.

## H6b
Browser regression covers realm boundary, CSRF, MFA/replay, logout and disabled scoped recovery without owner HTTP credentials. No actual browser or TLS evidence. NOT RUN.

## H7
Consolidated residual risks and gates: private recovery storage is not production workload isolation; optional epoch rehearsal is not universal process fencing; identity approval records do not prove authority; external dispatch remains at-least-once. See docs/architecture/STAGE3_H7_READINESS_REGISTER.md. All related security approvals remain open; no test execution or waiver.

## H8a
Correct identity ID validation and reject unknown/foreign scoped hash algorithms without weakening hash verification. Residual storage integrity, legacy broker corruption, production fencing and dispatch races remain open. NOT RUN.

## H8b
Runtime catalog check now expects one tenant_scope policy per tenant table, no destructive tenant grants, and specified enabled security triggers. Catalog shape is not proof of correct function/policy bodies or defense against compromised runtime SQL. Positive version constraint staged. NOT RUN.

## H8c
Disposable browser fixture guard, private temp files, server cleanup and distinct synthetic CI owner/runtime credentials; no production control or verification claim. H5c and all outstanding recovery/authorization review gates retained. NOT RUN.

## Stage 4A planning risks
Public registration introduces account enumeration/pre-hijacking, mail proof replay, duplicate ownership, stale applicant context, mass assignment, cross-case access and geography integrity risks. Candidate mitigations and approval gates in docs/architecture/STAGE4_REGISTRATION_DESIGN.md; not implemented or verified. Stage 4 must never activate identity/tenant/entitlement by email proof alone. Existing IAM, tenant and recovery blockers remain open.

## Stage 4A.2
Proposed deferment of password/normal IAM identity until approval mitigates pre-hijacking; private one-case status context and review revision protect application isolation; Stage 5 setup/entitlement checks prevent premature activation. Policy and implementation not approved; production thresholds and professional verification/retention unresolved. NOT RUN. See docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md.

## H8d
Accept valid ULID casing at tenant/member boundary without normalizing stored identifier. Reject malformed/overflow/trailing newline. Existing authorization and RLS retained; cross-tenant and revocation tests authored, NOT RUN. Collation and exact-head evidence pending.

## 2026-12-01 — Dashboard session controls

Baseline `df8d7b6b789df33705a87b1c4b2336151e8e099e`. Dashboard displays only the authenticated operator’s escaped email after the existing realm and MFA checks. Sign-out requires POST, CSRF, validated identity and platform realm with separation enabled. Uses existing logout audit and session invalidation; redirect target fixed. Existing API logout remains available. Verification: NOT RUN.

## 2026-12-01 — Stage 3 invitation issuer binding

Parent `adbbd465d5f686e8b18d8856f07c2b5b658d1c45`. Invitation issue records the issuer security version after identity revalidation. Registration and acceptance recheck the locked identity and the locked invitation under tenant scope. Account status and platform-role transitions invalidate prior invitations even after restoration. Historical unbound invitations require fresh authorized issuance; never backfill with the current version. Membership-only permission removal and regrant is a separate lifecycle concern. Before rollout, review an admin reissue path, schema-first deployment, lock contention and coordinated retirement of older writers/readers. Keep the migration forward-only; halt redemption if reverting the application would restore unbound acceptance. Added migration and source only; tests NOT RUN, migration not applied. H5c/H8 review and Stage 4–8 gates remain open.

## 2026-12-01 — Pending laboratory administrator invitation renewal

Parent `c1759b1caa93f59e78db43b073542215350ed05b`. Platform provisioning API now supports renewal for the original email of an outstanding administrator invitation on a pending laboratory. Fresh MFA, active platform authority, realm separation and CSRF apply. The locked organization serializes renewal and acceptance; replacement, outbox and audit commit together. Valid invitations are retained on retry. No subscription or account activation, new grants, schema or flags. Pending email delivery and real contention require verification. Regression source and API contract updated; tests NOT RUN (budget pause). Revert this increment to remove renewal while retaining issuer validation. Stage 4–8 gates remain open.

## 2026-12-01 — Platform invitation renewal UI

Parent `79804bb4b86a1b6e030339ed12c0562b9b9f8c42`. The platform shell links to the Stage 3 invitation maintenance page. Its GET uses the dashboard identity/realm/MFA gates. The Arabic form posts only to the existing renewal API with CSRF protection; fresh MFA and recipient matching are enforced server-side. No directory lookup, recipient disclosure, approval, entitlement or new permission. HTTP 204 acknowledges a usable invitation or a queued replacement, not mail delivery. Browser regression source covers guest denial, navigation and a real 409. Tests NOT RUN at owner request. Revert this UI increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Fresh MFA during administrator invitation renewal

Parent `1b649873cb9cca6e9c98912d082e1823cef2c41e`. The existing freshness denial carries a step-up marker. The renewal page offers the rate-limited existing MFA challenge only on that denial, clears the code, refreshes CSRF after session rotation and requires explicit resubmission. Recipient and laboratory input stay in page memory; no persistence or automatic renewal. HTTP regression source uses a real TOTP challenge for retry. Tests NOT RUN (budget pause); browser timing and session rotation require verification. No grants, migrations or flags changed. Revert this UI and response metadata increment together.

## 2026-12-01 — End own sessions from the platform shell

Parent `b98e81e0af08660a1d1cc2f31ff18e5f99aead93`. An explicit password-confirmed account control posts to the existing CSRF-protected, throttled revoke-all API. It clears the password field on submission and returns the operator to sign-in on success or expired identity. Security-version invalidation also affects outstanding issuer-bound invitations. No new API, grants, admin read path or migration. Browser regression source covers refusal, password clearing and retained session; existing backend regression covers successful all-session invalidation. Tests NOT RUN (budget pause). Revert this presentation increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Invitation delivery after renewal

Parent `1bbea39430efa0d15b7c17ca30332aca39c044b4`. The tenant-scoped invitation worker checks the stored invitation and issuer version before sending. Already revoked, expired, consumed, unbound or mismatched invitations are discarded with encrypted payload redaction and a separate terminal timestamp. Existing queue rows are checked through their token and recipient hashes. Apply the additive migration before the new worker and retire old workers together. Database checks precede mail dispatch; a concurrent state change after that check or a crash after send still requires redemption-side validation and at-least-once handling. Array-mail regression source covers renewal and repeated dispatch. Tests NOT RUN and migration not applied. No grants or activation. Rollback: stop dispatch and preserve terminal state before any source rollback.

## 2026-12-01 — Commit each invitation delivery independently

Parent `bed6e5c37061390835dccd47f28c79b8b0c7736b`. The invitation worker opens one tenant-scoped transaction per selected row, honoring the existing command limit, pending filters and SKIP LOCKED selection. Earlier sent, rejected and retry outcomes commit before the next item. A process failure after SMTP acceptance but before commit may still duplicate the current message, and transport I/O still holds that row lock. The regression observes a preceding discard from a second connection at the next mail event. Tests NOT RUN (owner budget pause); no schema, grants, deployment or merge. Rollback: revert this processing change without reverting stored delivery state.

## 2026-12-01 — Renew after delivery attempts are exhausted

Parent `9a95ec35d3b710e0492e698c9f85c968cd4ffa11`. A current invitation whose unsent outbox row reached five attempts can now be replaced through the existing authorized pending-lab renewal command. This transaction discards its payload, revokes the previous token and queues one replacement. A retry sees the pending replacement. Newly issued messages use the invitation ID as the outbox key. Historical independently keyed exhausted messages are matched by tenant and token hash in chunks; measure large tenant backlogs before rollout. SMTP acceptance before a reported failure can still produce obsolete mail. Existing discarded_at migration required; no additional migration. Regression source covers old and new keys, four vs five attempts and repeated requests. Tests NOT RUN. No production changes.

## Disposable laboratory application boundary
A forged form, replayed setup, duplicate address or attacker-supplied organization
must not create a membership. Use the restricted insert queue, sealed request,
locked review/activation and fresh MFA. Do not pass issuer credentials to the web
process. Reject unknown fields, forwarded requests and non-synthetic addresses.
The operator inbox is local test infrastructure with its own random key. Its
host-only app cookie is independent of the platform session. Treat all users with
local access to the disposable environment as test operators. Maintain production
flags off and no runtime grant until a separate reviewed rollout.

### Isolated manager dashboard and staff membership

[Employee pilot](../architecture/LABORATORY_TEAM.md). Threats include guessed foreign memberships, overposting, mixed roles, attachment of altered permissions, replay after cancellation, stale access after pause or grant, disclosure through counts and legacy write routes. Controls are scoped live roles, explicit member shape, permission revalidation during redemption, transaction and version checks, strict pilot gating, session freshness, redacted transactional audit and a private array-only inbox. Manager-visible email is confidential. The test operator can read all synthetic mail. This must never be used with customer identities. Review session cutover, protection of browser storage, audit retention, identity policy, mobile accessibility and load independently before any wider use.
