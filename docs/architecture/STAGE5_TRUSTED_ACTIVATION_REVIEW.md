# Stage 5 — trusted laboratory-manager setup and activation review

**Status: design approved for isolated local experimentation only. No runtime enablement.**
Base `63450eb0bd5f2a74ab42d697a131ac2cc69215ac`. The product rule is already approved: only the first
successful activation after password setup and MFA starts the selected
laboratory's subscription. An approval or a failed/incomplete setup consumes
no term. [Subscription decision](SUBSCRIPTION_RANKING_REQUIREMENTS.md#2026-12-01--initial-subscription-effective-date).

[PR #61](https://github.com/7spc/LI-system/pull/61) received a GitHub approval
from Hercule0 after its current source revision was posted. It is the
default-off synthetic **decision** path, not the activation service or its
approval. [#59](https://github.com/7spc/LI-system/pull/59) and
[#60](https://github.com/7spc/LI-system/pull/60) prove identity-free database
and browser fixtures; their setup booleans are not authenticated evidence.

## Source findings and prohibited shortcuts

- The [existing invitation service](https://github.com/7spc/LI-system/blob/63450eb0bd5f2a74ab42d697a131ac2cc69215ac/backend/app/Services/Provisioning.php#L152)
  can activate a pending organization on invitation acceptance. It is a
  different contract, and must not be called by this flow to activate a
  registration. The existing IAM web credential flow accepts active users;
  logging in there as a new pending applicant would require granting normal
  identity prematurely. Do not extend it or the recovery realm to skip the
  setup boundary.
- Neither the Super Admin's review/MFA nor a submitted password/MFA checkbox
  is evidence of the laboratory manager's setup. The registration reviewer
  has no start-subscription action. The billing clock must derive from a
  server-side commit, never from client timestamps, a dashboard refresh,
  approval, email dispatch or a setup-link GET.

## Proposed setup authority

1. **First laboratory for a new manager:** after an authorized approval and
   recorded plan revision/term, issue a distinct, expiring, single-use setup
   proof bound to that application and approval revision and the verified
   recipient. Its server-defined purpose is separate from invitation,
   ordinary login and recovery. A link/GET does not consume it or create an
   ordinary session. A confirmed exchange binds a narrow setup context to one
   applicant; it cannot open tenant routes, create accounts or start a term.
   Exact delivery provider, TTL, retry budgets and proof key custody are
   implementation review items, not implied defaults.
2. **Additional laboratory for an existing manager:** use that manager's
   existing ordinary identity and a fresh MFA confirmation. Require the
   approved second application to reference that identity; do not match or
   merge accounts by email, overwrite a password/factor, or touch the
   manager's first laboratory. If the identity is suspended, revoked or has
   platform history, refuse instead of quietly creating a substitute account.
3. Password completion and verified MFA must originate from the isolated
   server workflow; any provisional setup material is separate from normal
   IAM and returns no tenant privileges. On a new manager, the source for
   password/factor verification and retirement of provisional material needs
   separate review. Review any prior duplicate-facility hold before issuing
   or using setup; the first application is not altered by the second.

## Atomic completion and retry contract

Use the authoritative primary in a single application transaction, not the
two-database wiring of the current local measurement. Lock and recheck
the approval revision, dedicated setup proof/context, bound identity status,
facility eligibility, immutable plan revision, and setup assurance before
allowing changes. Existing lock ordering and revocation semantics need
review across the complete runtime flow.

- The successful commit establishes the reviewed binding to precisely one
  laboratory, opens that lab's authorized operational access and persists
  one effective-start event and time, audited with actor/case identifiers but
  no secret or contact payload. Preserve the originally approved tier/term
  revision. A failed audit or prerequisite changes none of those outcomes.
- A retry is scoped to the same authorized identity and application/revision.
  It returns the original result without recreating eligibility or active
  access if those were subsequently revoked. Do not send twice or reset the
  start; no provider call inside the transaction.
- Prefer additive, disabled source and no fallback to the legacy route.
  Disable new setup first on rollback; preserve committed start timestamps
  and audit, expire/invalidate unconsumed proofs under a reviewed procedure.
  No real prices, quotas or annual calendar/end-of-month conventions are
  introduced here.

## Required review and evidence before runtime

| Case | Expected outcome |
|---|---|
| Reviewer signs off, request link opened, password alone, or MFA alone | Pending setup, no operational access and no clock |
| Wrong applicant, wrong purpose/revision, expired link, already consumed token, duplicate hold, suspended identity | Denied; no fresh membership, billing clock, or contact discovery |
| Existing ordinary manager approved for a different laboratory | No credential replacement; first laboratory unchanged |
| Verified setup, one authorized activation | One lab binding, one entitlement start and audit in the same committed transaction |
| Overlapping commits, rollback, audit fault, retry after restart or revoked identity | No partial state, timestamp preserved, revoked access stays denied |
| Feature off; candidate outside isolated environment | No exposed setup/action and existing dashboard/login remain unchanged |

Approval being requested is **only** for the dedicated post-approval setup
context as the local next candidate, and for reuse of existing ordinary
identities on the separately approved second-lab path. Runtime and
authorization implementation review, duplicate/licence evidence, production
identity and data gates, delivery and deployment approvals remain separate.
The owner deferred full-loss super-admin recovery; do not change it.

Source review only: documents, no app/schema/team permissions, messages,
or production changes. No activation tests authored/run in this commit.


## 2026-12-05 — Local approval and exchange rehearsal

Hussein approved the design for isolated local experimentation only. See
[the proof exchange rehearsal](../../tests/verification/stage5-setup/README.md).
It exercises a dedicated one-use proof and restricted context, with no actual
password or MFA enrollment, existing-manager linkage, email, IAM permissions,
or subscription activation. Production decisions and independent review remain
open. The design-only draft was not a runtime approval.


## Local follow-up — provisional password and verification

The [isolated enrollment rehearsal](../../tests/verification/stage5-setup/README.md)
continues the approved local-only experiment. It verifies a server-side
authenticator code against the restricted setup context after password
creation. It cannot enroll into normal IAM, open the dashboard, or start a
subscription. Existing-manager and atomic operational activation remain open.


## Local follow-up — atomic simulated activation

The [rehearsal](../../tests/verification/stage5-setup/README.md) consumes the
server-verified setup and commits simulated manager access, subscription
start, and one audit event in the same PostgreSQL transaction. Overlap,
audit rollback, restart, and loss of the first browser reply were verified.
This fixture is not a Laravel runtime candidate. Existing-manager linkage,
real tenant membership/entitlement transfer, and deployment gates remain open.


## Local follow-up — existing-manager linkage

The [second-lab rehearsal](../../tests/verification/stage5-setup/README.md)
uses the same synthetic manager identity and existing factor, and leaves
first-lab membership, subscription and credentials unchanged. A seeded
ordinary fixture session stands in for real IAM; no Laravel login, actual
tenant grants, or production deployment has been integrated or approved.


## Local follow-up — Laravel session and actual first-lab access

The [explicit verification run](../../tests/verification/stage5-setup/README.md#laravel-session-adapter-rehearsal)
drives Laravel's real sign-in, cookie session, CSRF, realm, authenticator,
and RLS-scoped authorization before the synthetic write. It preserves
the existing first-lab permissions and rollback includes real TOTP replay
state. This registers no runtime route or real second-lab membership.


## Local follow-up — audited plan authority

The [same-primary handoff](../../tests/verification/stage5-setup/README.md#audited-plan-decision-handoff-on-the-same-database)
requires a current, separately recorded approval and its audit row before
Laravel verifies the activation code. This is not an import or activation
from #61's separate synthetic store. Role separation and exact plan
preservation passed locally; the actual registration writer is not wired.
