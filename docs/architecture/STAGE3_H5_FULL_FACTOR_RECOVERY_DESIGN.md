# H5a — full-factor-loss recovery policy proposal and fail-closed enrollment
Baseline 37eb424da9c0c7c305c0b521323a6f87c1b0e030; ADR 0004 BR-001/002, BR-015/016, BR-025–028; SEC-T04; S0-02/06/09 open.

## Existing assurance and implemented change
Password reset is not MFA recovery. Existing one-use recovery codes remain valid second factors. Password-only login must not overwrite an already confirmed factor. Treat either existing confirmed secret or confirmation timestamp as a reason to refuse fresh enrollment and confirmation, including inconsistent records; privileged middleware also requires nonempty confirmed secret in addition to timestamp, verified email and session assurance. No automatic repair, factor clearing, recovery endpoint, CLI, grant, migration or new dependency. Existing genuinely never-enrolled accounts retain normal enrollment. Corrupt historical records require an independently reviewed incident response, not password-only re-enrollment.

## Proposed full-factor-loss policy — not yet approved
- Independent identity proofing by a designated recovery verifier, not by the target or email access alone; record opaque case reference, identity/version and realm, decision/time and verifier identity. Never store identity documents or factor secrets in audit or ordinary application tables.
- Propose distinct designated verifier and approver, neither the target, with fresh strong authentication and scoped authority. Organizational accounts must have appropriate tenant authority; do not let an institution operator approve a platform identity. An ordinary platform role alone is not proof of designation. No unilateral self-approval, no generic support override. Exact approver roster, evidence policy, time limits, notification channels and retention require owner/security/privacy approval.
- Proposed lifecycle: requested -> independently verified -> approved -> executed or expired/rejected. Bind to immutable account ID, realm, security_version/recovery_generation and single-use case. Revalidate all actors/authority and expiry under ordered locks; audit each decision and atomic execution, with replay, stale-case, role-change, and failure denial. Never accept client-supplied flags as proof of verification.
- Execution design must require controlled factor replacement, invalidate old factors/codes and sessions/tokens, prevent normal password-only enrollment from becoming a bypass, and require fresh authentication plus new factor confirmation before any privileged access. Do not implement a clear-MFA-and-relogin shortcut. Notify account via independently verified channels; review delivery, revocation, consent and privacy.
- Last/only super admin or all operators unavailable: fail closed and follow an independently approved offline emergency process using designated recovery authorities and protected credentials. Bootstrap reuse forbidden. No emergency credential or bypass mechanism is defined here. Establish authorities and exercise disaster recovery before production. No real approvals, reset or credentials are introduced in H5a.

## Verification and remaining gates
Three regression methods cover password-only platform attempt, partial confirmed record and missing factor secret with stale/synthetic session assurance. Existing normal enrollment, recovery-code and password-reset tests retained. NOT RUN: PHPUnit, lint, PHPStan, browser, SQL, scans, performance. Independent review NOT VERIFIED. H5b approval/immutable case design and controlled replacement remain pending; no production execution permitted without approved policy and independent review. No merge or deployment.

H5b stages inactive private append-only case and decision storage; see STAGE3_H5_RECOVERY_CASE_STORAGE.md. No approved authority or executable recovery process. H6 may proceed independently; H5 remains blocked on explicit policy/security approval.

## 2026-12-01 — Platform sign-in during factor loss

Parent `8d8bedc979b3714aea29e58058ea62ff07117928`. Platform sign-in explains the existing one-use recovery-code path and the full-factor-loss lockout. The entered factor is masked and cleared on submission. A browser regression covers rejected factor, cleared field and denied dashboard access; tests NOT RUN. No recovery authority or factor replacement workflow is enabled. Next H5c owner decision: designate distinct verification and approval roles, including independent coverage if the sole Super Admin is the affected account. Security/privacy review and remaining policy choices are open.

## 2026-12-01 — Recovery verification channel

The owner specified email verification for full-factor-loss recovery. Record email as the requested verification channel. The subsequent decision below resolves the approval flow. The existing design requires independent proof and approval for replacement; no verifier or approver was designated. No email challenge, factor reset or production change is implemented by this decision.

## 2026-12-01 — Recovery approval decision

The owner selected independent approval. Verification of the registered mailbox opens a recovery request. Independent proof and approval are required before controlled factor replacement. Authority designation and last-operator coverage remain open. Policy only; runtime implementation and review pending.

## 2026-12-01 — Sole platform owner and total factor loss

The owner confirmed sole operation and selected manual infrastructure-level incident recovery for the sole Super Admin if every registered factor and recovery code is lost. This supersedes the earlier second-person designation request for this specific case. No in-app request or approval workflow or backup passkey is requested for this scenario. Normal authentication and recovery-code use continue. Administrative database access is an operational prerequisite claimed by the owner, not a verified recovery capability. The exact offline procedure, audit trail and recovery drill remain unverified before production. Other accounts and laboratory application approvals retain their existing policies. Documentation only; no database access, credential changes, tests or deployment.

## 2026-12-01 — Sole-owner recovery handoff

Parent `6f980852c335ec736e57681da3a375e1c63cfa4c`. [Incident procedure outline and rehearsal criteria](STAGE3_SOLE_OWNER_RECOVERY_DRILL.md). Owner policy recorded; controlled replacement and drill evidence outstanding. Tests and drill NOT RUN. Documentation only.
