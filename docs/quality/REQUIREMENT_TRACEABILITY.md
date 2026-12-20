# Requirements-to-tests traceability
**Status:** Historical planned mappings with later implemented regression source and revision-specific evidence appended. Stage 3 remains unverified; see docs/architecture/STAGE3_H7_READINESS_REGISTER.md.

| Requirement / family | Planned executable evidence | Priority | Current state |
|---|---|---|---|
| IDN-001..007 | Tenant lifecycle, MFA, patient link, break-glass and cross-facility negative integration tests | P0 | BLOCKED |
| CAT-001..002 | Versioned catalog, units, reference interval clinical fixtures | P1 | NOT RUN |
| ORD-001..004 | Order state machine, idempotency, add-on, cancellation and provenance tests | P0/P2 | NOT RUN |
| SPC-001..004 | Barcode uniqueness, two identifiers, custody and reprint tests | P0 | NOT RUN |
| DEV-001..003 | Protocol simulators, spoofing, malformed/duplicate messages and calibration gates | P1 | NOT RUN |
| RES-001..007 | QC, clinical sign-off, critical escalation, amendments, reports and downtime tests | P0 | NOT RUN |
| PAT-001..002 / DOC-001 | Patient and doctor access relationship negative tests | P1/P2 | NOT RUN |
| NOT-001..005 | Atomic outbox, replay, private notifications and delivery failure tests | P0/P1 | NOT RUN |
| FIN-001..003 / INV-001..003 | Ledger, reconciliation, expiry and stock movement tests | P1/P2 | NOT RUN |
| OPS-001..002 | Tenant-safe metrics, Arabic/English, RTL and accessibility tests | P1 | NOT RUN |
| PLT-001..010 | Contracts, boundaries, desktop/mobile, deployment, scale and recovery tests | P0/P1 | NOT RUN |
| SEC-001..009 | ASVS-mapped, tenant isolation, privacy, audit, supply chain and release-gate evidence | P0 | NOT RUN |

## Traceability rule
Every P0 requirement needs explicit test IDs, expected outcome, clinical/security reviewer where applicable and a linked executed artifact before clinical release. Expand family rows into individual requirement IDs as modules are implemented. The present table is a coverage plan, not a claim of verified requirements.


| PERF-REQ-01..07 | Concurrent reads, dedup, search cancellation, tenant cache isolation, safe retries, idempotent writes and clinical conflicts | P0/P1 | NOT RUN |
| PERF-DB-01..02 | Representative tenant-scoped query plans, index and write trade-off benchmarks | P1 | NOT RUN |
| PERF-UI-01..02 | Accessible skeletons, stale/error states, route splitting and virtualization | P1 | NOT RUN |
| PERF-LOAD-01 | Peak concurrency, backpressure and noisy-tenant evidence | P1 | NOT RUN |


| HARD-SEC-01..05 | MFA/session revocation, tenant IDOR, protected reports, clinical concurrency, supply chain | P0 | NOT RUN |
| HARD-REL-01 | Encrypted backup restore and measured RTO/RPO | P0 | NOT RUN |
| HARD-PERF-01..02 | Indexed queries, API latency/concurrency, noisy tenants | P1 | NOT RUN |
| HARD-UI-01, HARD-REQ-01 | LCP/INP, skeleton/lazy UI, safe request management | P1 | NOT RUN |
| HARD-OPS-01..02 | Worker fairness, outage behavior and PHI-safe observability | P1 | NOT RUN |
| HARD-SCALE-01 | Evidence-gated replicas/partitioning/report projections | P2 | NOT RUN |

## 2026-11-13 implemented foundation mapping (supersedes identity-only planning rows)
| Requirement | Implemented executable evidence | Scope |
|---|---|---|
| IAM-001..003 | `backend/tests/Feature/FoundationTest.php` platform/tenant provisioning, MFA, escalation cases | Non-clinical initial-admin and staff policy |
| IAM-004..007 | Cross-tenant API, branch/module, composite-role-FK, recipient/replay/expiry/revocation tests | Actual PostgreSQL IAM schema and runtime role |
| IAM-008..011 | CSRF, throttling, password-reset replay, MFA recovery/replay, session status/version and concurrent reset/login tests | Laravel HTTP integration |
| IAM-013..015 | No platform implicit tenant grant; append-only audit and audit-failure tests; admin-removal denial | No clinical or break-glass endpoint |
| SEC-T15 partial | `scripts/reliability/pitr_drill.py` | Disposable physical backup/WAL/PITR/RLS drill, production recovery unverified |
| PLT / reproducibility | Committed Composer lock, `application-foundation.yml`, PHPStan | App bootstrap and dependency checks |

Patient links, clinical workflows, production infrastructure, broad load/security assessments and human release approvals remain NOT RUN or BLOCKED as recorded in TEST_EVIDENCE.md.

## Unified web shell increment A
BR-001/002, BR-025–028 partial presentation: `tests/client-foundation.test.mjs` covers three public services, no privileged links or credential collection, valid anchors, RTL and responsive/keyboard style declarations. Four equivalent static assertions executed against fetched source; CI/Node/browser not yet verified. Single-origin deployment, server realm separation, actual MFA/registration and platform access remain unimplemented in this increment.

## Unified web stage 3 increment B
BR-001/002 and BR-025–028 partial; SEC-T04/T12: seven added FoundationTest cases cover realm selection, denial of cross-realm credentials/routes, CSRF, MFA reset, legacy-session invalidation, platform grant/revocation and rollback. Feature flag default off; actual execution not yet verified. Realm-aware UI/recovery and independent security review pending; no launch claim.

## Unified web increment C
BR-001/002 and BR-025–028 partial: `FoundationTest::test_platform_sign_in_page_is_gated_and_separate` covers disabled route, noindex, POST form, separate endpoints and absent privileged links from legacy identity. NOT RUN; browser testing and independent review pending.

## Super Admin dashboard shell
FoundationTest dashboard cases cover guest, ordinary realm, missing MFA, revoked platform role, disabled realm flag and authorized presentation. NOT RUN. Live directory, audit reads, subscription and quota workflows require separate evidence.

## Stage 3 increment D — same-origin public landing
BR-001/002, BR-025–028 partial: FoundationTest::test_unified_landing_is_public_and_does_not_expose_administration, client-foundation source parity and existing browser identity suite extended for root response, local CSS, no credential/privileged navigation, disabled account controls and mobile widths. NOT RUN; no live login integration, deployment or release approval.

## Stage 3 increment E1
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_account_forms_fail_closed_without_javascript and no-JS checks in identity.cjs. Existing invitation/MFA browser workflow preserved. NOT RUN; no realm activation.

## Stage 3 E2a
BR-001/002, BR-025–028 and SEC-T04 partial: FoundationTest::test_password_reset_rejects_suspended_identity_even_with_valid_token and ::test_platform_password_reset_preserves_confirmed_mfa_and_realm_boundary. NOT RUN; realm-specific recovery not implemented.

## Stage 3 E2b proposed
BR-001/002, BR-025–028, SEC-T04: planned realm-bound token, role/version change, concurrent redemption, legacy cutover/rollback and MFA tests in STAGE3_RECOVERY_REALM_DESIGN.md. BLOCKED pending policy review; tests NOT RUN.

## E2c1 scoped storage
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_storage_is_inactive_and_runtime_cannot_read_it and ::test_scoped_recovery_storage_rejects_invalid_binding_and_lifetime. NOT RUN. No token lifecycle evidence.

## E2c2a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_service_binds_realm_and_consumes_token_once and ::test_scoped_recovery_service_rejects_stale_version_and_expired_token. NOT RUN; real concurrency and lifecycle writer coverage pending.

## E2c2b
SEC-T04 / BR-001/002, BR-025–028 partial: FoundationTest::test_scoped_recovery_generation_invalidates_restored_account_state and ::test_scoped_recovery_generation_invalidates_revoked_then_restored_platform_role. NOT RUN; concurrent writer tests pending.

## E2c3a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_api_is_disabled_by_default, ::test_scoped_recovery_request_is_uniform_and_realm_is_server_selected, ::test_scoped_recovery_api_rejects_wrong_realm_and_preserves_mfa. NOT RUN; worker/SMTP/cutover not implemented.

## E2c3b
SEC-T04 / BR-001/002, BR-025–028 partial: FoundationTest::test_scoped_recovery_worker_retries_same_token_and_fences_old_lease and ::test_scoped_recovery_worker_discards_ineligible_and_stale_delivery. NOT RUN; real concurrent workers, lease expiry and SMTP evidence pending.

## E2d
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_pages_are_disabled_by_default and ::test_scoped_recovery_pages_keep_form_and_links_in_the_server_realm. NOT RUN. Real browser and end-to-end verification pending.

## E3a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_unified_recovery_pilot_links_only_the_correct_realm and ::test_unified_recovery_pilot_denies_legacy_redemption_and_delivery; static landing preview parity updated. NOT RUN. Actual cutover remains blocked.

## E3b
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_transition_requires_explicit_test_opt_in and ::test_scoped_recovery_transition_invalidates_both_stores_without_changing_identity. NOT RUN. Production cutover and rollback evidence pending.

## E3c
SEC-T04 / BR-001/002, BR-025–028 partial: FoundationTest::test_recovery_rate_limit_handles_malformed_email_and_shares_realms and ::test_scoped_recovery_worker_rechecks_claim_before_delivery. NOT RUN; browser and real concurrency pending.

## H1a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_platform_session_never_revives_after_role_revocation_and_restore, ::test_suspended_then_restored_account_never_revives_old_session, ::test_platform_assignment_history_cannot_be_deleted, ::test_identity_security_version_cannot_decrease. NOT RUN. Native/fixture compatibility and concurrency not verified.

## H1b
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_credential_changes_invalidate_old_sessions_even_after_restoration, ::test_mfa_confirmation_rejects_replaced_pending_enrollment, ::test_password_rehash_captures_current_security_version; extended enrollment assertion. NOT RUN.

## H2a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_runtime_user_column_permissions_are_narrow, ::test_runtime_cannot_write_administrative_identity_columns, ::test_runtime_has_no_scoped_recovery_table_permissions. NOT RUN; effective role/trigger compatibility pending.

## H2b
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_runtime_database_boundary_accepts_restricted_role_and_rejects_owner, ::test_runtime_database_boundary_rejects_effective_column_grants, ::test_runtime_database_boundary_rejects_role_membership_and_unforced_rls. NOT RUN.

## H2c1
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_synthetic_recovery_role_contract_separates_intake_worker_and_redeem. NOT RUN; no workload service integration or production role deployment.

## H2c2
BR-001/002, BR-015/016, BR-025–028, SEC-T04 partial: FoundationTest::test_platform_role_rehearsal_requires_explicit_opt_in, ::test_platform_role_lifecycle_is_audited_idempotent_and_invalidates_versions, ::test_platform_role_lifecycle_rejects_self_tenant_promotion_and_stale_actor, ::test_platform_role_lifecycle_rolls_back_when_audit_insert_fails, ::test_bootstrap_cannot_restart_after_all_platform_roles_are_revoked. NOT RUN.

## H3a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_worker_skips_invalid_ready_row_and_fences_expired_acknowledgement, ::test_scoped_recovery_cleanup_is_bounded_and_preserves_current_tokens, ::test_scoped_recovery_issue_rejects_expired_request_deadline. Expiry regression corrected to isolate generation. NOT RUN.

## H3b
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_workers_skip_locked_rows_and_recover_rolled_back_preparation and ::test_scoped_recovery_mail_failure_retries_same_token_and_stops_at_five_attempts. NOT RUN.

## H4a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_recovery_mode_state_is_private_to_trusted_database_roles, ::test_recovery_mode_fence_requires_explicit_opt_in, ::test_recovery_mode_fence_rejects_stale_epoch_after_cutover_and_rollback. NOT RUN; integration and concurrency pending.

## H4b1
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_http_and_worker_reject_stale_process_epoch, ::test_fenced_recovery_requires_explicit_epoch_and_blocks_legacy_fallback. NOT RUN.

## H4b2
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_legacy_recovery_token_is_bound_to_identity_and_rejects_restored_account, ::test_legacy_recovery_token_rejects_email_change_then_restoration, ::test_legacy_recovery_runtime_cannot_rewrite_binding_or_expiry. NOT RUN.

## H4c1
BR-001/002, BR-015/016, BR-025–028, SEC-T04 partial: FoundationTest::test_recovery_transition_times_out_while_other_connection_holds_shared_mode_lock, ::test_recovery_transition_audit_failure_rolls_back_both_stores_and_epoch. NOT RUN.

## H4c2
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_legacy_queue_rejects_stale_identity_and_old_email_only_payload, ::test_legacy_queue_retries_durable_token_and_rejects_stale_acknowledgement, ::test_legacy_queue_cleanup_rejects_expired_request_and_preserves_current_request. NOT RUN.

## H5a
BR-001/002, BR-015/016, BR-025–028, SEC-T04 partial: FoundationTest::test_password_only_platform_session_cannot_replace_confirmed_mfa, ::test_partial_confirmed_factor_cannot_be_overwritten_by_password_only_enrollment, ::test_missing_confirmed_factor_secret_denies_privileged_access_even_with_session_assurance. NOT RUN.

## H5b
BR-001/002, BR-015/016, BR-025–028, SEC-T04 partial: FoundationTest::test_mfa_recovery_case_storage_is_private_to_trusted_roles, ::test_mfa_recovery_case_decision_history_rejects_self_approval_and_invalid_order, ::test_mfa_recovery_case_expiry_and_rejection_are_terminal. NOT RUN; no executable approval or recovery.

## H6a
BR-001/002, BR-025–028, SEC-T04 partial: tests/client-foundation.test.mjs internal browser IAM contract regression. NOT RUN; OpenAPI parser/runtime conformance and browser evidence pending.

## H6b
BR-001/002, BR-025–028, SEC-T04 partial: backend/tests/browser/realm.cjs, tests/Support/browser_realm_seed.php; NOT RUN. Enabled scoped recovery browser coverage pending.

## H7
Consolidated BR-001/002, BR-015/016, BR-025–028 and SEC-T04 partial scope; H5c full-factor authorization/replacement BLOCKED, H8 verification pending. No additional executable coverage claimed. BR-018–024 geography remains independent PR #52; BR-005–012 registration/subscription/delegation not delivered by this PR.

## H8a
BR-001/002, BR-025–028, SEC-T04 partial: FoundationTest::test_scoped_recovery_corrupt_hash_denies_reset_and_does_not_poison_worker, ::test_legacy_queue_preserves_lowercase_laravel_identity_id; strengthened uniform legacy delivery and stale-epoch tests. NOT RUN.

## H8b
BR-001/002, BR-013–016, BR-025–028, SEC-T04 partial: FoundationTest::test_runtime_boundary_rejects_destructive_tenant_privileges_and_policy_drift, ::test_runtime_boundary_rejects_disabled_security_trigger, ::test_identity_security_version_must_be_positive_on_insert. NOT RUN.

## H8c
BR-001/002, BR-013–016, BR-025–028 and SEC-T04 remain partial/unverified. Existing test source retained; browser harness guard/cleanup staged. No new runtime test results. See docs/architecture/STAGE3_H8C_VERIFICATION_HANDOFF.md.

## Stage 4A — planning
BR-005 and associated BR-001/002, BR-003/004, BR-013–016, BR-018–028: proposed registration verification, applicant boundary, geography hierarchy, audit and concurrency cases in docs/architecture/STAGE4_REGISTRATION_DESIGN.md. Design only, no executable tests added for this increment; NOT RUN. Implementation blocked on approved design/upstream gates.

## Stage 4A.2
BR-005 and associated requirements: proposed R4-01–08 negative/concurrency matrix (duplicate identity, proof race, applicant isolation, approval/setup/entitlement separation, geography, audit rollback, legacy compatibility) in docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md. Planned acceptance criteria, NOT RUN. No executable test coverage claimed.

## H8d
BR-013/014, BR-015/016, BR-025–028 partial: tests/iam/tenant_transaction_test.php, tests/iam/laravel_tenant_transaction_test.php and FoundationTest::test_lowercase_tenant_and_membership_ids_preserve_exact_scope_and_authorization. NOT RUN.

## 2026-12-01 — Dashboard session controls

Baseline `df8d7b6b789df33705a87b1c4b2336151e8e099e`. BR-015/016 partial: own-session identity and sign-out in the platform dashboard. Cross-organization reads and administrative actions remain gated. Verification: NOT RUN.

## 2026-12-01 — Owner approval for laboratory application review

Baseline `6cde832ed0ddc1e9ac55ff8b4bfc0c6950581c5d`. BR-005 and Stage 5 handoff: see [approved manual review, decision fields and post-approval state](../architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md). Remaining policy choices and upstream implementation gates stay open. Documentation only. Tests NOT RUN. Rollback: revert this documentation change and retain decision history.

## 2026-12-01 — Initial subscription effective date

The Super Admin selects the tier and monthly or yearly term at approval. The term starts once, when activation succeeds after password setup and MFA and the laboratory administrator gains operational access. Pending setup or failed activation consumes no subscription time. Retrying the same activation preserves its original effective timestamp. Owner-approved Stage 5 product requirement. Documentation only. Tests NOT RUN. Parent `9a8087ad2f1ce3dade9d5b69b079ee8562279920`.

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


## 2026-12-01 — Additional laboratory from a manager account

Parent `2b5c3701b8782698fc7d268d4c617214f3c243ea`. [Application flow and acceptance cases](../architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md#additional-laboratory-from-an-existing-manager-account). Independent facility review, tenant membership and effective subscription for each laboratory, with a shared ordinary identity. Design only; no runtime implementation, migration or test execution. Stage 3 gates remain open.

## 2026-12-01 — Invitation delivery after renewal

Parent `1bbea39430efa0d15b7c17ca30332aca39c044b4`. The tenant-scoped invitation worker checks the stored invitation and issuer version before sending. Already revoked, expired, consumed, unbound or mismatched invitations are discarded with encrypted payload redaction and a separate terminal timestamp. Existing queue rows are checked through their token and recipient hashes. Apply the additive migration before the new worker and retire old workers together. Database checks precede mail dispatch; a concurrent state change after that check or a crash after send still requires redemption-side validation and at-least-once handling. Array-mail regression source covers renewal and repeated dispatch. Tests NOT RUN and migration not applied. No grants or activation. Rollback: stop dispatch and preserve terminal state before any source rollback.

## 2026-12-01 — Commit each invitation delivery independently

Parent `bed6e5c37061390835dccd47f28c79b8b0c7736b`. The invitation worker opens one tenant-scoped transaction per selected row, honoring the existing command limit, pending filters and SKIP LOCKED selection. Earlier sent, rejected and retry outcomes commit before the next item. A process failure after SMTP acceptance but before commit may still duplicate the current message, and transport I/O still holds that row lock. The regression observes a preceding discard from a second connection at the next mail event. Tests NOT RUN (owner budget pause); no schema, grants, deployment or merge. Rollback: revert this processing change without reverting stored delivery state.

## 2026-12-01 — Renew after delivery attempts are exhausted

Parent `9a95ec35d3b710e0492e698c9f85c968cd4ffa11`. A current invitation whose unsent outbox row reached five attempts can now be replaced through the existing authorized pending-lab renewal command. This transaction discards its payload, revokes the previous token and queues one replacement. A retry sees the pending replacement. Newly issued messages use the invitation ID as the outbox key. Historical independently keyed exhausted messages are matched by tenant and token hash in chunks; measure large tenant backlogs before rollout. SMTP acceptance before a reported failure can still produce obsolete mail. Existing discarded_at migration required; no additional migration. Regression source covers old and new keys, four vs five attempts and repeated requests. Tests NOT RUN. No production changes.

## 2026-12-01 — Application duplicate review proposal

Parent `48cdf245daae33269e762f03a77074680bbec74e`. Proposed matching and reviewer outcomes for duplicate facilities, branch exceptions, retries and concurrent approval in [Stage 4A registration policy](../architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md#proposed-duplicate-facility-handling-for-the-review-queue). Owner acceptance pending. Documentation only; tests NOT RUN.


## 2026-12-06 — Stage 4/5 storage slice only

| Requirement | Evidence | Exclusions |
| --- | --- | --- |
| BR-005, BR-018–024 (partial) | [Candidate storage and exact test evidence](../architecture/LABORATORY_APPROVAL_STORAGE_CANDIDATE.md) | No public intake, geographic coverage claim, activated product or complete Stage 4/5 path |

## 2026-12-08 — BR-005 bounded dashboard reader

`LaboratoryReviewQueueTest` verifies the real Arabic dashboard route in Laravel
with PostgreSQL evidence and the restricted disposable role. It covers flag/grant
independence, actual TOTP sign-in and role revocation, minimized projection,
two pages, cursor and CSRF rejection, and failure to disclose on audit failure.
No evidence here for public intake, acceptance/activation writes, provider
integration, representative performance or production authorization.

## 2026-12-08 — BR-005 intake-to-queue pilot

The existing `LaboratoryReviewQueueTest` now creates a synthetic case and
confirms its captured email proof on the same app route before check-in to the
normal platform queue. Licence/authority, actual approval and activation
remain separate coverage.

## 2026-12-08 — BR-005 candidate decision

`LaboratoryReviewQueueTest` exercises the real app screen and POST with
synthetic verified evidence. Evidence-authoring, production matching,
setup, activation and start-date behavior are not implemented by this candidate.

### Protected laboratory workspace entry
BR-009/010 groundwork and BR-013/014 scope only. FoundationTest covers guest,
realm-disabled, pre-MFA, cross-tenant, malformed and platform-session denial
and the authorized projected workspace. The restricted-runtime Chromium
realm scenario opens a synthetic laboratory owned by the signed-in
organization account and checks four widths. No change to role grants, tenant
transactions, production flags, notifications, or subscription policy.

### Personal workspace selection
BR-009/010 groundwork and BR-013/014 isolation. FoundationTest covers own
two-lab directory, other-lab redaction, inactive membership, unauthorized
session, missing grant, and malformed/ordered cursor. The existing realm
browser workflow follows a synthetic lab from the directory. The callable
is not granted to ordinary runtime by migration; test fixture access only.

## 2026-12-08 — BR-005 evidence verification and duplicate hold

The combined `LaboratoryReviewQueueTest` now goes through the real attestation
form for the confirmed case, verifies independent manual attestations and audit,
and uses a second PostgreSQL connection to exercise matching serialization.
Production issuer validation and reconciliation remain outside the pilot.

## 2026-12-08 — Stage 5 setup ticket issuance
`LaboratoryReviewQueueTest` also exercises ticket binding, denial before approval
and after evidence revision, digest-only storage, expiry window, denial of
repeat issuance and missing app privileges. No redemption or enrollment in
this candidate.

### BR-005, BR-006–008 and BR-013/014 · Local web application to workspace
See [the contract and test plan](../architecture/LABORATORY_WEB_HANDOFF.md).
The existing laboratory-pilot.cjs covers rejection, blocked access and two-lab choice.
The additional local-dev/inbox-smoke.cjs covers actual web submission, the named
single lab, the private inbox, CSRF, password and MFA. Both run in the isolated
browser rehearsal. Evidence belongs to the exact commit's laboratory workflow.

## 2026-12-17 · Super Admin dashboard

BR-005/006–008/011/015–016, OPS-002 partial. Browser pilot validates the confirmed web boundary and actor activity, and the inbox smoke checks mobile, RTL/LTR, filters, analytics and activation timing.
[Scope, evidence and rollback](../architecture/PLATFORM_DASHBOARD.md).

### BR-009/010 employee subset · BR-013–016 · IDN-002/003

[Manager and employee dashboard](../architecture/LABORATORY_TEAM.md) maps the organization gate, invitation and access mutations to the team tests in FoundationTest.php and local-dev/team-smoke.cjs. Check results for the candidate SHA. No clinical role, subadmin delegation, subscription enforcement or live deployment evidence.

## 2026-12-20 · BR-018–024 partial coverage

[Integration and gates](../architecture/GEOGRAPHY_INTEGRATION.md) for #52 joins 0ba979a6b8c0a7b97329631914a49a43174eb0b0 with main c97de07bd615b23c3e7cefdfe01c4d85dbfc98ec. Geography owns IraqCatalog and the optional platform directory. The ten staged migrations supply 19 governorates, 20 districts and 24 subdistricts. The historical queue remains closed. The 2026 comparison holds two discrepancies despite a balanced national total. No address backfill. Keep registration synthetic.

Local evidence tests passed (4), client tests passed (8 + 4 + 14), strict quality contract passed. GeographyTest, geography_checks.sql, laboratory-pilot.cjs, geography-smoke.cjs and the 100k/1M index measurements need hosted confirmation. Recheck the exact PR head and owner review. No national completion, clinical transition or deployment. Review the 130 child candidates and current legal parents separately.
