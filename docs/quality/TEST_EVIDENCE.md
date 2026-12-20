# Foundation verification evidence — 2026-11-13

**Historical results below are revision-specific, not PASS evidence for Stage 3 draft PR #53.** See the H7 readiness register and latest entries for current branch status.

Scope: working branch implementing identity/tenant foundation, starting from main `529cf3f3d19182f00a9a724d3bd2944d38bfa1c7`. The PR commit SHA and GitHub Actions artifacts identify the remotely tested revision. Local environment: Debian 13, PHP 8.4.27, PostgreSQL 17.11, Composer 2.11.2; lockfile resolves for PHP 8.3. CI targets PHP 8.3/PostgreSQL 16 as a second environment. Synthetic data only.

| Check / command | Local result | Evidence / limits |
|---|---|---|
| `composer install` | PASS | Installed from committed dependency lockfile; bootstrap succeeds |
| `php artisan migrate --force` with isolated owner credentials | PASS | Both actual IAM migrations on a disposable PostgreSQL database |
| `psql -f scripts/database/grant_runtime.sql` | PASS | Runtime cannot own/bypass RLS, grant platform roles, or read/mutate audit |
| `vendor/bin/phpunit` | PASS, 29 tests / 117 assertions | HTTP, actual schema, CSRF, login, MFA/recovery replay, reset, enumeration response, session revocation, invitation lifecycle, IDOR, role FK, audit-outage fail-safe behavior, concurrency and restricted role tests; final CI artifact is authoritative |
| `vendor/bin/phpstan analyse` | PASS | Larastan/PHPStan level 5, app paths, no suppression baseline |
| `composer validate --strict --no-check-publish` | PASS | Manifest/lock schema |
| `composer audit --locked` | PASS | No reported vulnerability advisories at execution; not proof of absence of vulnerabilities |
| `python scripts/reliability/pitr_drill.py` | PASS | Physical base backup, archived WAL, named recovery point, excluded post-target writes, preserved RLS. Tiny local synthetic recovery 0.242 seconds, total 1.233 seconds; **not production RTO/RPO** |
| `python scripts/quality_gate.py --strict` | PASS | Repository documentation contract only |
| `python -m unittest discover -s tests -p 'test_quality_gate.py' -v` | PASS: 3 tests | Existing contract regressions |
| `python -m unittest discover -s tests/reliability -v` | PASS: 11 tests | Existing backup manifest/config regressions |
| `php tests/iam/authorization_decision_test.php` | PASS: 13 cases | Existing policy prototype, not application evidence |
| `php tests/iam/tenant_transaction_test.php` / `laravel_tenant_transaction_test.php` | PASS | Existing transaction contract scenarios |
| `node --check backend/public/identity/account.js` | PASS | Syntax only |
| Real Chromium account flow/responsive test | BLOCKED locally | Workspace disallows Chromium Unix sockets; headless-shell download failed. Executable Playwright test and CI step added; do not claim browser PASS without its Actions result |
| Production SMTP/TLS, worker supervision, offsite encrypted backup and fenced failover | NOT RUN / BLOCKED | No selected production environment credentials available |
| External secret scan, broad SAST/DAST, performance/load/soak, clinical validation | NOT RUN | PHPStan/dependency audit and targeted regressions do not substitute for these |

## Independent review and fixes
A separate read-only security reviewer checked auth/session/MFA, provisioning, RLS grants and account client. Findings fixed: concurrent login rehash versus password reset; session grants preceding failed audit; synchronous recovery enumeration; unsupported example cache store; stale actor authorization during revocation; logout on audit failure. Final targeted source re-review found no new blocking issue in those fixes. This is not a complete penetration test or production certification.

## Release constraints
No production changes, PHI, real emails, billing changes, or repository visibility changes were performed. The migration is forward-only; deployment needs compatible rollback and tested backups. CODEOWNERS and hosting-plan restrictions remain owner-managed release gates. Preserve this distinction when reporting completion.

## 2026-11-25 stage 3 increment D
Baseline 14cd0fdaed645824d642299e5df0083ea0494b21. GitHub source inspection only; user reports Actions budget exhausted. npm test, backend/vendor/bin/phpunit, PHPStan, lint, security scans, browser identity suite and load checks NOT RUN. No new verification success claimed. CI and independent review mandatory before merge/release; hosting protection NOT VERIFIED.

## 2026-11-25 stage 3 E1
Baseline dc507c471cc5250dae73aa585554a51c1edafa70. Source inspection only; PHPUnit, PHPStan, lint, Node/browser, security and performance checks NOT RUN (Actions budget reported exhausted). Independent security review, S0 approval and branch protection NOT VERIFIED.

## 2026-11-25 E2a
Baseline 16938305a4144db2a3923dc3d9cc2c18b221d0c8. Source inspection; PHPUnit, PHPStan, lint, browser, security and performance checks NOT RUN. CI budget exhaustion reported by owner; independent review/S0 and branch protection NOT VERIFIED.

## 2026-11-25 E2c1
Baseline f34bec81c5da59f4923101f73b1147504dc3413e. Source inspection only; migrations, PostgreSQL tests, PHPStan, lint, scans, browser and performance NOT RUN. No production change. Independent review and hosting protection NOT VERIFIED.

## E2c2a
Baseline 4f8fd82f071df0c072bb55c543ece26861fdf528. Source inspection only; PHPUnit, migrations, lint, PHPStan, scans, browser, performance NOT RUN; independent review and branch protection NOT VERIFIED. No activation.

## E2c2b
Baseline a222d771404cadb18bdc3dcef5dfbfaa5a10fa98. Source inspection only; PostgreSQL migration, PHPUnit, lint, PHPStan, security, browser, performance NOT RUN. Independent review and hosting protection NOT VERIFIED; no activation.

## E2c3a
Baseline 7bf882444801b91edc72cb03c291c0760bd67c89. Source inspection only; migrations, PHPUnit, PHPStan, lint, scans, browser and performance NOT RUN. Independent review and hosting protection NOT VERIFIED. No production activation.

## E2c3b
Baseline 0e8378be4f3666df5a7cc8144b38d3ece5309cc3. Source inspection only; migrations, PHPUnit, PHPStan, lint, scans, browser, concurrency and load NOT RUN. Independent review and hosting protection NOT VERIFIED; no external mail or activation.

## E2d
Baseline 1d58a68c440847078f1cd9a389262e9990bb450a. Source inspection only; PHPUnit, browser, lint, static analysis, security scans and performance NOT RUN. Independent review and hosting protection NOT VERIFIED. No production changes.

## E3a
Baseline 9323df5382441c3e4123ae4248cdb865982797e9. Source inspection only; PHPUnit, Node, browser, migrations, lint, PHPStan, scans, concurrency and performance NOT RUN. Independent review/hosting protection NOT VERIFIED. No production change.

## E3b
Baseline c7faf49bf44973e94388abc45d82984d5427cb17. Source inspection only; synthetic transition not executed. PHPUnit, lint, PHPStan, browser, scans, concurrency/performance NOT RUN; independent review and hosting protection NOT VERIFIED. No data changes or activation.

## E3c
Baseline cfd651de1588e380f1175e729021cd822c66fa8f. Manual source inspection only; PHPUnit, PHPStan, lint, browser, migration, scans, SMTP, concurrency and performance NOT RUN. Independent review and branch protection NOT VERIFIED. No activation or merge.

## H1a
Baseline 4f2dfd6a50a3974c6d3c4a8a592cb68e48037361. Source inspection only; migrations, PHPUnit, PHPStan, lint, browser, security scans, concurrency/performance NOT RUN. Independent review and hosting protection NOT VERIFIED. No migration or activation.

## H1b
Baseline 1b4980755be422c0ff5ea617cd3fdb903fc76fdd. Source inspection only; migrations, PHPUnit, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED. No production action or merge.

## H2a
Baseline 49cfeaf2f09bd8fae889268b524137dc0343f1fd. Source inspection only; grant script not applied; PHPUnit, migration, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review/hosting protection NOT VERIFIED. No production action.

## H2b
Baseline 083df6028aea7b8f6ec64efb58e841ae388c9d7d. Source inspection only; no ACL/DDL fixtures executed. PHPUnit, migrations, grants, lint, PHPStan, browser, scans and performance NOT RUN. Independent review/hosting protection NOT VERIFIED. No production action.

## H2c1
Baseline 7da0372b4992b700681d54528e1a1141e1cc6ab9. Source inspection only; synthetic roles not created, ACL fixture not applied. PHPUnit, migrations, lint, PHPStan, scans and concurrency/performance NOT RUN. Independent review NOT VERIFIED; no production change.

## H2c2
Baseline 05a24eda492a5ca2d308e0a834d15aaf64d18552. Source inspection only; no role or audit failure fixtures executed. PHPUnit, migrations, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED; no production changes.

## H3a
Baseline d759f79bf5003316b05f7f8e05ee63b30d360e0e. Source inspection only. No cleanup executed. PostgreSQL, PHPUnit, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED; no production action.

## H3b
Baseline 10e875aadcdb14f94f393f092b1384cb4d996c05. Source inspection only. PostgreSQL two-connection and mock mail regressions written, NOT RUN; migration, lint, PHPStan, browser, scans, failover/performance NOT RUN. Independent review NOT VERIFIED. No production action.

## H4a
Baseline 1b43c00e48b06dfe53f65389d286102372f9f5cc. Source inspection only; migration and grant script not applied. PHPUnit, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED. No production action.

## H4b1
Baseline a7b4424e9caa2e614556c8efe1c3b2caad995e4b. Source inspection only; PHPUnit, PostgreSQL, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED. No production action.

## H4b2
Baseline 349ae501952ac468f1fe7e9877638f2d305b1cb6. Source inspection only; migration/grants not applied. PostgreSQL, PHPUnit, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED; no production action.

## H4c1
Baseline 117afc0b1df147f60ff7a115837b363b9ae48acc. Source inspection found malformed SQL delimiter; corrected in unapplied migration. Two transition tests written, NOT RUN. No SQL, migrations, PHPUnit, lint, PHPStan, browser, scans or performance executed. Independent review NOT VERIFIED.

## H4c2
Baseline b6ff6e6be2cf097422e630882b2b22b1b3849b00. Source inspection only; migration, queue processing, notification, PHPUnit, lint, PHPStan, browser, scans and performance NOT RUN. Independent review NOT VERIFIED; no production action.

## H5a
Baseline 37eb424da9c0c7c305c0b521323a6f87c1b0e030. Source inspection only, three regression tests written. All tests, lint, PHPStan, browser, scans and performance NOT RUN. Independent review NOT VERIFIED; no production action.

## H5b
Baseline f3f65ee4a7851736a206c4c148eb92bc5636b3ee. Source inspection only; migration and grants not applied. PHPUnit, SQL, lint, PHPStan, browser, scans, concurrency/performance NOT RUN. Independent review NOT VERIFIED. No production action.

## H6a
Baseline 0692f5efecbdcd74b8b5e7899e7c62a54fb59ad9. Contract and static regression authored, NOT RUN. No YAML parser, Node, PHPUnit, browser, scans or CI execution. Independent review NOT VERIFIED.

## H6b
Baseline 57b0d4e9950b24e43c5446a4ff10747de87c2d9c. Synthetic browser fixture/CI step authored; NOT RUN. No seed, browser, PHP, SQL, lint, scans or CI executed. Independent review NOT VERIFIED.

## H7 — baseline metadata observation
Baseline 973458562c2260f197eeff134b486c4e5d4f6aa4: 11 completed workflows report failure; selected application/client/map workflows return zero artifacts and five selected jobs return zero steps. No submitted PR reviews. No confirmed assertion result or current failure cause; owner-reported budget constraint remains. All new execution NOT RUN; independent review and branch protection NOT VERIFIED. See docs/architecture/STAGE3_H7_READINESS_REGISTER.md. No test rerun or database/deployment action.

## H8a
Baseline 570c281150058a6a1948f7024d42bfe854c8675e. Source inspection corrections and regression authoring only; NOT RUN for all executable checks. No CI rerun, migration, mail or production action. Independent review NOT VERIFIED.

## H8b
Baseline c6695d003c9e964e85b29bc07fda89b27820a61d. Source review and three regression methods only. Migration, grant script, PostgreSQL, PHPUnit, lint, PHPStan, browser, scans and performance NOT RUN. Independent review NOT VERIFIED; no CI rerun or production action.

## H8c
Baseline c92f455869e00bca43379159323e624a5a84b568: 11 completed workflows failure; selected three runs zero artifacts and five jobs zero step summaries; zero submitted reviews. No assertion outcome or verified failure cause. Browser fixture and CI harness source corrections only; all execution NOT RUN. No manual rerun, migration, DB/mail or production action. Independent review NOT VERIFIED.

## 2026-11-27 — agent handoff / Stage 4A
Baseline 0d4444aa0200f99ef935ebec180d61be7e176738. Repository source and existing planning inspected; no executable checks, migrations, mail or database changes. NOT RUN; independent review NOT VERIFIED. Previous H8 evidence remains revision-specific. No manual workflow rerun or merge.

## Stage 4A.2
Baseline 0693c6f4aba1ad66a487c53b72125002c9b5c75f. Source and planning inspection; policy decision packet and handoff updated. Documentation only; no executable tests, migration, DB, CI rerun or deployment. NOT RUN; independent review NOT VERIFIED. Owner approval pending.

## H8d (2026-12-01)
Baseline 6d2bd193735d58086ff835fc075554c538406388. Source inspection only; standalone test additions and real-schema fixture authored. All executable checks NOT RUN; no DB, migration, manual CI rerun or deployment. Independent review NOT VERIFIED.

## 2026-12-01 — Dashboard session controls

Baseline `df8d7b6b789df33705a87b1c4b2336151e8e099e`. Browser regression source covers current operator email, missing-token denial, form submission and redirect, subsequent dashboard denial and wrong-realm denial. No tests executed by this change (owner budget pause). Parent Application foundation run 46591223404 stopped at composer audit --locked; no passing browser evidence for this increment. Verification: NOT RUN.

## 2026-12-01 — Stage 3 invitation issuer binding

Parent `adbbd465d5f686e8b18d8856f07c2b5b658d1c45`. Registration after issuer suspension/restoration and acceptance of an unbound invitation have regression cases in FoundationTest. Existing valid invitation cases retained. Added migration and source only; tests NOT RUN, migration not applied. H5c/H8 review and Stage 4–8 gates remain open.

## 2026-12-01 — Pending laboratory administrator invitation renewal

Parent `c1759b1caa93f59e78db43b073542215350ed05b`. Platform provisioning API now supports renewal for the original email of an outstanding administrator invitation on a pending laboratory. Fresh MFA, active platform authority, realm separation and CSRF apply. The locked organization serializes renewal and acceptance; replacement, outbox and audit commit together. Valid invitations are retained on retry. No subscription or account activation, new grants, schema or flags. Pending email delivery and real contention require verification. Regression source and API contract updated; tests NOT RUN (budget pause). Revert this increment to remove renewal while retaining issuer validation. Stage 4–8 gates remain open.

## 2026-12-01 — Platform invitation renewal UI

Parent `79804bb4b86a1b6e030339ed12c0562b9b9f8c42`. The platform shell links to the Stage 3 invitation maintenance page. Its GET uses the dashboard identity/realm/MFA gates. The Arabic form posts only to the existing renewal API with CSRF protection; fresh MFA and recipient matching are enforced server-side. No directory lookup, recipient disclosure, approval, entitlement or new permission. HTTP 204 acknowledges a usable invitation or a queued replacement, not mail delivery. Browser regression source covers guest denial, navigation and a real 409. Tests NOT RUN at owner request. Revert this UI increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Fresh MFA during administrator invitation renewal

Parent `1b649873cb9cca6e9c98912d082e1823cef2c41e`. The existing freshness denial carries a step-up marker. The renewal page offers the rate-limited existing MFA challenge only on that denial, clears the code, refreshes CSRF after session rotation and requires explicit resubmission. Recipient and laboratory input stay in page memory; no persistence or automatic renewal. HTTP regression source uses a real TOTP challenge for retry. Tests NOT RUN (budget pause); browser timing and session rotation require verification. No grants, migrations or flags changed. Revert this UI and response metadata increment together.

## 2026-12-01 — End own sessions from the platform shell

Parent `b98e81e0af08660a1d1cc2f31ff18e5f99aead93`. An explicit password-confirmed account control posts to the existing CSRF-protected, throttled revoke-all API. It clears the password field on submission and returns the operator to sign-in on success or expired identity. Security-version invalidation also affects outstanding issuer-bound invitations. No new API, grants, admin read path or migration. Browser regression source covers refusal, password clearing and retained session; existing backend regression covers successful all-session invalidation. Tests NOT RUN (budget pause). Revert this presentation increment independently. Stage 4–8 gates remain open.

## 2026-12-01 — Platform sign-in during factor loss

Parent `8d8bedc979b3714aea29e58058ea62ff07117928`. Platform sign-in explains the existing one-use recovery-code path and the full-factor-loss lockout. The entered factor is masked and cleared on submission. A browser regression covers rejected factor, cleared field and denied dashboard access; tests NOT RUN. No recovery authority or factor replacement workflow is enabled. Next H5c owner decision: designate distinct verification and approval roles, including independent coverage if the sole Super Admin is the affected account. Security/privacy review and remaining policy choices are open.

## 2026-12-01 — Sole-owner recovery handoff

Parent `6f980852c335ec736e57681da3a375e1c63cfa4c`. [Incident procedure outline and rehearsal criteria](../architecture/STAGE3_SOLE_OWNER_RECOVERY_DRILL.md). Owner policy recorded; controlled replacement and drill evidence outstanding. Tests and drill NOT RUN. Documentation only.

## 2026-12-01 — Symfony security patch update

Parent `bbdfd117582b0814066b291e18048723fe75eedc`. Application foundation job 142449253137 stopped at composer audit on HttpKernel, Mailer and Routing. Updated these three packages and the required HttpFoundation dependency to Symfony v7.4.24 in backend/composer.lock. Matched Packagist package metadata, archive references and upstream tag commits. The root manifest is unchanged. PHP/Composer was unavailable in the editing environment: the lock entries were synchronized from release metadata without running the solver. Composer validation, locked install, fresh audit and application tests remain outstanding; owner pause on test execution and Actions reruns remains in effect. Stage 3 is open.

## 2026-12-01 — Invitation delivery after renewal

Parent `1bbea39430efa0d15b7c17ca30332aca39c044b4`. The tenant-scoped invitation worker checks the stored invitation and issuer version before sending. Already revoked, expired, consumed, unbound or mismatched invitations are discarded with encrypted payload redaction and a separate terminal timestamp. Existing queue rows are checked through their token and recipient hashes. Apply the additive migration before the new worker and retire old workers together. Database checks precede mail dispatch; a concurrent state change after that check or a crash after send still requires redemption-side validation and at-least-once handling. Array-mail regression source covers renewal and repeated dispatch. Tests NOT RUN and migration not applied. No grants or activation. Rollback: stop dispatch and preserve terminal state before any source rollback.

## 2026-12-01 — Commit each invitation delivery independently

Parent `bed6e5c37061390835dccd47f28c79b8b0c7736b`. The invitation worker opens one tenant-scoped transaction per selected row, honoring the existing command limit, pending filters and SKIP LOCKED selection. Earlier sent, rejected and retry outcomes commit before the next item. A process failure after SMTP acceptance but before commit may still duplicate the current message, and transport I/O still holds that row lock. The regression observes a preceding discard from a second connection at the next mail event. Tests NOT RUN (owner budget pause); no schema, grants, deployment or merge. Rollback: revert this processing change without reverting stored delivery state.

## 2026-12-01 — Renew after delivery attempts are exhausted

Parent `9a95ec35d3b710e0492e698c9f85c968cd4ffa11`. A current invitation whose unsent outbox row reached five attempts can now be replaced through the existing authorized pending-lab renewal command. This transaction discards its payload, revokes the previous token and queues one replacement. A retry sees the pending replacement. Newly issued messages use the invitation ID as the outbox key. Historical independently keyed exhausted messages are matched by tenant and token hash in chunks; measure large tenant backlogs before rollout. SMTP acceptance before a reported failure can still produce obsolete mail. Existing discarded_at migration required; no additional migration. Regression source covers old and new keys, four vs five attempts and repeated requests. Tests NOT RUN. No production changes.

## 2026-12-01 — Dashboard registration status copy

Parent `8ec152165ce26284756a3974f8c96e9a1662aad4`. Protected dashboard describes review, plan selection, effective activation and independent additional-laboratory applications. Queue explicitly marked unavailable. Presentation only, no data access or registration decisions. Duplicate-licence handling remains proposed. Extended dashboard view regression source; tests NOT RUN under owner pause.

## 2026-12-02 — Local Composer lock verification

Verified the backend manifest and lock from `db8b1e19e79bde646eb941dc2bd7e9ef94026fb8` with Composer 2.11.3 on PHP CLI 8.4.28, using the repository's configured PHP platform 8.3.0. Strict validation (`composer validate --strict --no-check-publish`) passed. After enabling the required fileinfo extension locally, `composer install --dry-run --no-plugins --no-scripts --no-interaction` passed with 114 planned installs including dev dependencies and no ignored platform requirements. `composer audit --locked --no-interaction` exited 0 and reported no security vulnerability advisories. This supersedes the outstanding lock-validation and fresh advisory checks for this lock. No actual install, Laravel bootstrap, application tests, CI rerun, migration, security sign-off or merge. Stage 3 verification remains open.

## 2026-12-02 — Local dependency installation and Laravel CLI bootstrap

Source revision `ef4123bec976a6317f98f1e2e7018d974cf8570d`. Materialized the two locked Composer inputs and 64 backend bootstrap, configuration, source, route, view and storage files in a disposable directory, checking their Git blob IDs. Installed all 114 locked packages including development dependencies with Composer 2.11.3 and PHP CLI 8.4.28 (manifest platform 8.3.0). Re-ran install with project scripts enabled. Initially package discovery required enabling the local PDO extension; after that the normal install and discovery exited 0. Artisan reported Laravel Framework 12.72.0. With an ephemeral local application key, route:list --json reported 39 routes, 11 with platform in their path. GET|HEAD platform/dashboard listed web, throttle:identity, identity, RequireWebRealm:platform and mfa. CLI registration only. No application tests, HTTP authorization assertions, database migration, CI rerun, deployment or merge. Database-backed and independent review gates remain open.

## 2026-12-02 — Dashboard authorization on local PostgreSQL

Authorized single local regression on source `e3cef96edc2e01f45a81ce396a0c83a31e1ee8b0`. PostgreSQL 16.16 on loopback, disposable li_test database, PHP 8.4.28, PHPUnit 11.5.58. All 17 migrations applied as schema owner; grant_runtime.sql applied and application used restricted li_app. Command: `vendor/bin/phpunit --filter '/::test_platform_dashboard_requires_platform_realm_and_mfa$/' tests/Feature/FoundationTest.php`. PASS, exit 0, 1 test and 11 assertions. Guest 401; ordinary realm 403; platform session without MFA 403; MFA-verified platform operator 200; revoked platform assignment 401. Session assurance supplied by test fixtures. Browser login, actual MFA challenge and remaining suites not exercised. Local server stopped. No Actions, production change or merge. Other test execution remains paused.

## 2026-12-02 — Platform sign-in through Chromium

Source `6628050aeb457bc7ad50273a2fbd3af6149f9492`. Targeted local Playwright browser journey with Chromium headless 156.0.8078.79, PHP 8.4.28 and disposable PostgreSQL 16.16. Used repository realm seed, local HTTP router, restricted li_app for HTTP, fresh browser context and synthetic platform credentials. PASS: sign-in page 200, password POST 200, dashboard before MFA 403, one-use recovery code challenge 204, dashboard navigation 200 with own email visible, sign-out POST 303 to sign-in, subsequent dashboard request 401. One targeted journey; authenticator-generated TOTP, browser matrix and full suite not exercised. Database and HTTP server stopped; fixture removed. No Actions or production change. Independent review and remaining Stage 3 gates are open.

## 2026-12-03 — Platform authenticator browser regression draft

Baseline `e25836a9485beb96fd5b7cb82e15c51ddeb2d399` (foundation/platform-dashboard-session). Stage 3 follow-up: preserve the one-use recovery-code coverage and add a separate synthetic platform operator with no recovery code. The browser submission checks password-only denial, successful authenticator sign-in and denial when the same authenticator code is used in a second password-only session. No application code, roles, flags, migrations or CI configuration changed. Patch applicability and JavaScript syntax checked locally against the baseline source. Browser execution and PHP lint NOT RUN; the execution pause remains. After approval, start only the disposable realm environment and run `node tests/browser/realm.cjs --platform-authenticator-only`. Rollback: remove this test-only increment. Next: authorize a targeted isolated PostgreSQL/Chromium run; Stage 4A policy and independent review remain separate gates.

## 2026-12-03 — Laravel security patch for Stage 3 verification

Baseline `d42e72e14fedf43b63a2b73f655a73c56df26884`, verification-only draft PR #54. Ten of eleven triggered workflow suites passed. Application foundation passed install and physical recovery; the identity job stopped at `composer audit --locked` due to two newly published Laravel advisories and did not run subsequent integration or browser tests. Raised the minimum Laravel 12 version to 12.74 and regenerated the lock with Composer's minimal-changes solver: only `laravel/framework` moved (12.72.0 to 12.74.0). Strict Composer validation and locked audit passed locally; the audit reported no advisories. Website static checks, 11 reliability unit tests and PHP lint for the IAM permission gate and browser seed also passed locally. Exact-head rerun pending; no workflow or production change. Rollback: stop the verification branch rather than reverting to a known affected dependency on a candidate for deployment.

## 2026-12-03 — Stage 3 static analysis corrections

Verification baseline was the Laravel-patched head on draft PR #54. Hosted Composer audit passed; Application foundation then stopped at PHPStan. Declared the database-backed recovery generation property already created by migration, made nullable provisioning-row checks explicit, ordered null guards before their dependent values, identified the legacy freshness check as clock-dependent, and routed the existing throttling lookup through Laravel's documented password facade. Preserved database and recovery rules, freshness rechecks and CI gates. Local PHPStan and syntax PASS; full browser and PostgreSQL results pending exact-head CI. Revert these corrections as one commit if necessary and keep the draft gated.

## 2026-12-03 — PostgreSQL recovery queues: check immediate eligibility and retry assertion

Draft PR #54 run 47105776728 passed Composer audit, PHPStan, grants and migration. PHPUnit ran 146 tests and reported six failures; Chromium steps did not run. Set scoped recovery's initial available timestamp from the same application clock and value as creation (as the legacy enqueue does) so the fresh row is immediately eligible at the worker's comparison precision. In the legacy retry test, read the initial ciphertext on a cloned query builder so PostgreSQL's limited update does not leave a ctid selection on the builder used by the later ciphertext assertion. Assertions, phase/lease checks, grants, and CI remain intact. Local PHP lint and static analysis run before push; hosted verification pending. Revert this increment if needed; no schema or production changes.

## 2026-12-03 — Hold invitation deliveries whose outcome is unknown

Parent 1228a6f72c8b0c35b23c0bc36208f926eb668933. A PostgreSQL 16.16 rehearsal confirmed the old worker sends the same invitation twice when transport accepts but acknowledgement is interrupted. Added an additive outbox claim timestamp and commits before contacting the mailer. Verified pre-transport failures remain bounded-retry candidates; ambiguous sends stay held and are excluded from exhausted-failure renewal. An unresolved claim triggers a generic warning. Regression source covers acknowledgement loss, absence of database locks during send, and retry following a known preparation error. Independent CI and production/provider reconciliation remain separate. Pause legacy workers before rollout; do not revert to claim-unaware workers after cutover. No real SMTP, merge, or production change.

## 2026-12-03 — Read-only invitation delivery reconciliation

Parent 6ce164f17acc39185eeccaf8d7c94e8a6f30b90f. Added an opaque correlation reference to invitation mail and a bounded command for a single organization. The report selects only the correlation reference, start time and attempt count; untracked historical claims remain held. The command never decrypts, retries or edits records. Provider visibility, a permitted operations resolution workflow, and production use remain unverified. Regression source covers correlation stability and tenant isolation. No production or provider contact. Roll forward without deleting unresolved evidence.

## 2026-12-03 — Postmark candidate and staging-only correlation

Parent 507990bd28330c0e604d6f030ff02f6710eb6a44. Repository exposes generic SMTP configuration; no live provider was verified. Prepared an opt-in Postmark Sandbox metadata mapping and documented how an authorized operator can search Postmark by opaque reference. Default off, restricted to staging/testing, link/open tracking disabled on this path. Added in-memory regression for opt-in and no production metadata. Provider lookup and live delivery remain NOT RUN. No identity changes, credentials, real messages, new dependencies, or production configuration. Disable the staging option to revert metadata without altering queue rows.


## 2026-12-06 — dormant laboratory approval storage review candidate

See [exact local commands, outcomes and review gates](../architecture/LABORATORY_APPROVAL_STORAGE_CANDIDATE.md).
Targeted tests do not grant live authority. Hosted check status, independent
review, release and rollout are separate; evidence is synthetic only.

## 2026-12-08 — Laboratory review queue candidate

- Local PostgreSQL 17.12 / PHP 8.4.28: standalone approval rehearsal PASS:
  queue 1/50, ledger 3/67, evidence 5/101 (tests/assertions). The queue regression
  exercised 51 eligible synthetic cases with no duplicates across two pages.
- `node --test tests/client-foundation.test.mjs`: 8 PASS.
- Changed PHP lint, PHPStan app, Pint on new PHP, published CI's Composer
  validation (`--strict --no-check-publish`) and locked audit passed. Composer's
  additional package-publishing validation flags a pre-existing property;
  this application is not being published as a Composer package.
- Chromium, hosted checks, provider delivery, live grants and release-scale
  performance: NOT RUN for this candidate. No deployment.

## 2026-12-08 — Synthetic laboratory email confirmation in app

- Disposable PostgreSQL and actual Laravel routes: `LaboratoryReviewQueueTest`
  passed with 81 assertions (intake rollback on invalid geography; in-process
  mail captured once; default-off and forwarding checks; GET read-only;
  CSRF/grant required; wrong and reused proof denied; exactly one evidence
  revision shown through the regular super-admin queue; no approval).
- Ledger and evidence standalone regression suites passed (3/67 and 5/101).
  PHP lint, PHPStan app, JS syntax, Composer validation/audit and client
  foundation tests passed locally.
- Chromium, sandbox provider integration on this head, public intake and
  release-scale performance: NOT RUN. No real emails, approvals or activation.

## 2026-12-08 — Laboratory registration to approval merge candidate

- Targeted disposable PostgreSQL rehearsal passed: combined app workflow
  1/109, approval ledger 3/67, review evidence 5/101 (tests/assertions).
  The combined regression exercised the Arabic decision page, no approval
  with email alone, held-case presentation, CSRF and TOTP replay rejection,
  exact verified evidence, one plan choice, stale decision review, no activation, and
  continued denial to the ordinary account.
- Local PHPStan, scoped Pint, Composer app validation and audit, client
  foundation and repository quality contract passed.
- No deployment, live mail, real evidence, activation or capacity claims.
  Hosted checks and independent code-owner review apply to the merge head.

## 2026-12-08 — Reviewer writing and matching
- Targeted Laravel/PgSQL combined journey reached 126 assertions, including
  the real attestation POST, missing/CSRF checks, independent licence and
  authority references, signed fingerprint persistence, audit, different
  issuer, key drift denial, and a second connection waiting on the matching lock. The winning
  claim committed and the retry was held rather than rejected or merged.
- Existing truncate guard regression updated only to include the new
  referencing claims table, preserving its expected database denial.
- PHPStan app and Composer validation/audit passed. Browser, live grants,
  real issuers, provider and production release verification are not part of
  this evidence.

## 2026-12-08 — Scoped setup issuance
The combined disposable route/DB regression passed with 137 assertions.
It verifies pre-approval denial and exact current review, ticket digest only,
15-minute validity, confirmed recipient binding, no repeat, no ticket access
by the app role, and no creation of the target organization. The acceptance
and subscription workflows remain outside this candidate. Existing tests for
forbidden truncation now include the referencing ticket table.

## 2026-12-17 · Super Admin dashboard

Local working tree on ea2be980, Node 24.24 and Python 3.12. npm test, npm run test:api-client, npm run test:native-auth passed 8, 4 and 14 tests. python -B scripts/quality_gate.py --strict, 3 quality tests and 6 offline Postmark tests passed. PHP/PostgreSQL/Chrome are not installed together on the editing host. Consult the exact head revision's Foundation and Laboratory pilot checks for executed integration results. Physical Windows and representative load not run.
[Scope, evidence and rollback](../architecture/PLATFORM_DASHBOARD.md).
