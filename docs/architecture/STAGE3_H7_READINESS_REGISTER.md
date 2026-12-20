# H7 — Stage 3 consolidated readiness and handoff register
Status: DRAFT / BLOCKED for merge, activation and release. Reviewed source baseline 973458562c2260f197eeff134b486c4e5d4f6aa4, PR #53, base f59d575241e073b9db31799c679af02ad6665e9a. Snapshot 2026-11-26. This is a maintainer source/metadata review, not an independent audit or executable evidence. Baseline comparison: 65 commits ahead, 0 behind, 95 changed files, +5906/-84. These are pre-H7 figures, not the final PR size.

## Current behavior and scope
| Increment | Source status | Evidence / outstanding gate |
|---|---|---|
| Stage 3 A–E | Arabic public preview and Laravel root, separate platform sign-in, hardened forms and gated pilot navigation | Default public login/register disabled; pilot only ordinary sign-in link; no advertised privileged link; no completed self-registration |
| H1 | Identity/version triggers, session reload, credential and enrollment binding | Migration, concurrent role/status/credential regression and independent review NOT RUN |
| H2 | Restricted runtime catalog/ACL checks; scoped role contract and offline role-lifecycle rehearsal | Production least-privilege recovery credentials and audited role writers absent; existing broad permitted user writes are not proof of token-bound database authorization |
| H3 | Scoped token expiry/lease/cleanup and worker retry source; failure and concurrency regression fixtures | Real PostgreSQL and SMTP, process crash, duplicate send and delivery race evidence NOT RUN |
| H4 | Persistent mode/epoch and scoped fence rehearsal; legacy token/queue identity binding and durable delivery | Production fencing across all processes absent; optional pilot flags/owner and older binaries bypass rehearsal; mixed payload compatibility, coordinated invalidation, backup/restore, real contention and timing review open |
| H5a/b | Fail-closed enrollment; private immutable recovery case and decision storage | Not an executable authorization or MFA replacement service; actor authority, fresh authentication, audit linkage, retention and approved recovery policy unresolved |
| H5c | BLOCKED; not implemented | Owner/security/privacy designate independent verification and approval authorities, tenant scope, case lifetime, last-operator offline recovery, controlled replacement; no bootstrap reuse or clearing factors as fallback |
| H6a/b | Internal OpenAPI 0.2.0 (16 operations); static route parity and realm-enabled/scoped-disabled browser test source | Parser/runtime contract conformance, invitation/tenant/native contract completeness, actual browser, enabled scoped browser, platform enrollment, TLS and accessibility evidence open |
| Stage 8 preview | Gated platform dashboard shell, no real administrative read boundary or metrics | Stages 4–7 required before operational dashboard; subscription ranks are proposed product requirements, not billing or search implementation |

All new regression source is unexecuted for this baseline; historical test results from other commits remain historical. No stages are certified or fully closed. H7 is documentation only.

## Configuration and security boundaries
- `LI_WEB_REALM_SEPARATION_ENABLED` and `LI_NATIVE_API_ENABLED` default false. Do not enable in production pending review. Normal legacy login/recovery remains before cutover, but new legacy code changes token and queue compatibility once deployed.
- `scoped_recovery_test_enabled`, `scoped_recovery_transition_test_enabled`, `recovery_mode_fence_test_enabled`, `platform_role_lifecycle_test_enabled` are literal false defaults for synthetic harness only; `recovery_mode_expected_epoch` defaults null. Not environment deployment switches. Do not assign owner credentials to HTTP or workers. Mode table is not an authoritative production gate yet.
- Normal runtime is `li_app`; scoped tokens/requests, recovery mode and MFA case/decision storage remain private. No new runtime grants for these tables. Reviewed migration order and grant application must precede testing. Do not roll back to unbound token acceptance or restore obsolete binaries against changed payloads.
- No clinical data, active subscriptions, public main-admin self-registration, billing, operational rank search, patient mobile authorization or legacy retirement in this PR. Geography PR #52 is independent; all recognized lower-level areas and measured indexes remain unverified. ADR 0004 remains governing dependency order.

## GitHub evidence observed on baseline
11 completed pull-request workflows report failure. Selected Application foundation (45859388751), Client foundation checks (45859388587), Project map integrity (45859389072) each report zero artifacts. Five selected jobs have zero returned step summaries (140046126457, 140046127292, 140046125214, 140046126303, 140046127595). No PR review submissions returned. This is not proof that tests ran or that a specific code assertion failed. Prior owner-reported Actions budget exhaustion is context; current failure cause not independently established. Do not rerun while budget constraint remains. Branch protection and independent approval not verified. No new test, migration, deployment or database activity performed.

## H8 handoff — exit criteria, not execution instructions for production
| Gate | Required evidence / proposed responsible function | State |
|---|---|---|
| Source consistency | Engineering reviews full diff and known PHP/SQL/JS issues, migration/ACL ordering, lock ordering, test fixtures, route/default flag behavior; reconcile unresolved defects | BLOCKED pending review |
| Build and supply chain | Engineering: locked install, composer validate/audit, syntax, PHPStan, Node, quality/map checks, secret/dependency/static scans on exact head | NOT RUN |
| PostgreSQL | QA/engineering: disposable PostgreSQL 16 migrations as separate owner, grants as reviewed; runtime ACL, schema, session, MFA, recovery, RLS, audit rollback and multi-connection tests as applicable | NOT RUN |
| API/browser | QA: parse OpenAPI 3.1, verify live requests/status/headers, run both browser suites, isolated scoped pilot with reviewed least privilege; accessibility and responsive evidence | NOT RUN |
| Recovery operations | Operations/security: staging TLS/SMTP, lease/crash and delivery race, transition quiescence/fencing, safe backup restore, measured queue/lock behavior, recovery drill | BLOCKED |
| MFA full-loss | Product/security/privacy approve authority and evidence policy, then separately reviewed controlled replacement with adversarial tests; no bypass | BLOCKED |
| Review and merge | Independent code/security reviewers, required protected branch checks, reproducible exact-head artifacts, explicit owner authorization | BLOCKED |

The roles above are proposed accountability functions, not assigned people or approvals. No production change or waiver authorized. Keep #53 draft; do not merge, deploy, switch flags, grant owner access or discard existing tests. H8 can inspect and repair source without executing tests, but actual verification and closure remain blocked until required evidence exists. Stages 4–7 remain downstream; do not interpret H7 as permission to skip gates. Revisit H5c when policy approved.

H8a source review identified and corrected ULID case mismatch, malformed/foreign scoped token hash handling and regression fixture issues; see STAGE3_H8A_SOURCE_REVIEW.md. H8 exit criteria still BLOCKED/NOT RUN.

H8b extends database boundary catalog checks and stages a positive version constraint; see STAGE3_H8B_DATABASE_BOUNDARY_REVIEW.md. H8 executable exit criteria remain BLOCKED/NOT RUN; no production or merge approval.

H8c adds verification handoff and disposable browser harness safety corrections; see STAGE3_H8C_VERIFICATION_HANDOFF.md. All execution remains NOT RUN; Stage 3 closure, H5c and release are BLOCKED.
