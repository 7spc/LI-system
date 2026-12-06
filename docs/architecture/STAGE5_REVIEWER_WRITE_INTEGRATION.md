# Stage 4/5 — review of the approval writer integration

**Source review only, not runtime or release approval.** Review baseline:
ledger candidate `f013389d438d413a5eca555d45dbe62b068a1452`; main
`63450eb0bd5f2a74ab42d697a131ac2cc69215ac`; Stage 4 #55
`a8fd24931fe4f778477b0bad3897ca57c2cb3476`; decision UI #61
`5301d6214fce97f6ee199003a1fe420d046bc5aa`. Owner-approved pilot remains
isolated and synthetic. No application data, grants or routes changed.

## Findings

1. **Blocking: there is no real source of reviewable registration evidence.**
   #55's `stage4_fixture.applications` uses a disposable database and its
   queue only proves synthetic email confirmation. It does not prove licence,
   applicant authority, duplicate-hold disposition or a stable application
   revision. Main's invitation/provisioning flow has a different contract.
   Neither is a valid source for populating the ledger.
2. **Blocking: #61's decision is not atomic with live reviewer authority.**
   `LocalPlanChoice::forReviewer` uses an IAM transaction, then calls
   `choose_plan` on a separate fixture connection. The latter sees only email
   verification and a fixed application. A commit there is not undone by
   rollback on the IAM connection. The submitted licence/authority values
   are confirmations from the form, not persisted review evidence. Do not
   adapt this by forwarding those fields to the ledger.
3. **Blocking: reviewer method and session proof need an explicit contract.**
   `SessionIdentity`, `RequireWebRealm` and `RequireMfa` are useful front
   guards, but the write needs its own recheck. The generic `step_up_at` is
   populated both on enrollment and by `AuthController::challenge` after
   `Mfa::verify`, which accepts either an authenticator code or a recovery
   code. It carries no method or action binding. If approvals require a
   dedicated authenticator challenge, do not infer one from that timestamp.
   Recommend action-bound authenticator step-up for approval/invalidation;
   factor eligibility and freshness are for security review, not new policy
   approved by this document. Existing sign-in/recovery stays untouched.
4. **Blocking: the ledger protects history, not the facility as a whole.**
   Its lock serializes two revisions for one application. It does not
   serialize two separate applications with different reserved target IDs
   for the same licence/issuer. An exact match must hold the second case
   for manual reconciliation without touching the first. Do not add global
   uniqueness on unreviewed licence strings or silently strip leading zeros.

## Proposed minimal implementation order

### 1. Stage 4 durable review source, no approval endpoint

Build a private same-primary repository for one synthetic locality, using
stable application ID and immutable reviewed revisions. Each submitted
revision binds the intended new lab, verification-event reference, validated
geographic references and (for the authenticated additional-lab path) the
ordinary applicant ID. Capture licence verification, applicant authority,
and hold disposition as distinguishable review evidence, not one Boolean.
Keep private source data outside audit and routine queue projections. Treat
the present pilot IDs and actor IDs as synthetic; do not copy them into live
tables. No activation, external email, release or national-directory assumptions.

### 2. Review a single transaction boundary before granting an adapter access

- Transport can select an application, expected revision and tier/term.
  A validated operation key supports retries. Actor, evidence, target/first
  lab, status, plan-catalogue version and timing are resolved server-side.
  Use existing CSRF, throttling, platform realm and identity middleware
  with explicit session-epoch and recent approved MFA proof checks.
- Recheck identity/version under the primary identity lock. Existing
  platform assignment changes advance the user's security generation.
  Specify and verify a consistent lock order with role updates before
  taking any additional role lock. Release/cutover must preserve the
  existing drain/quiescence requirement rather than assuming an unlocked
  epoch read fences all in-flight transactions.
- Under reviewed lock order, re-read the authorized application revision,
  verification/withdrawal state, geographic chain, licence/authority
  evidence and duplicate hold. A private facility-claim boundary must cover
  review decisions across different application IDs; its identity/exception
  semantics need approval. Keep locks short and never do network I/O in
  this transaction.
- Bind the immutable registration evidence revision to the appended approval
  event and its reviewer. Same DB transaction as the authorization check;
  no database owner credentials in a web process, no broad grants to
  `li_app`, no two-connection emulation. Only an authorized, identical replay
  gets its original receipt. A different actor, case, revision or payload
  must not receive that receipt or append a new event on the same key.
- Only return pending setup. Later activation must lock and re-read the
  latest revision, and may never fall back to an older approval. Independent
  review of activation, membership and subscription start remains separate.

## Review acceptance and delivery boundary

| Check on the future implementation | Required outcome |
| --- | --- |
| Verified email only; missing separate authority or licence evidence; stale evidence; unresolved duplicate | No approval row, no setup proof, no membership |
| Ordinary, revoked or old-epoch reviewer; missing/stale step-up; wrong action or factor when required | Same denial, no case contents returned |
| Withdrawal or eligibility change committed first | Latest state prevails; re-review required |
| Two application IDs contend for the same verified issuer/licence | First history unchanged; second held for review; no automatic second approval |
| Authorized identical retry; conflicting replay; transaction fails after append | Same original receipt only for authorized identical retry; no partial audit or state on failure |
| Approval then invalidation | History retained; no setup from superseded decision |
| Approval without successful manager setup | No operational access or subscription start |

This increment ran source and exact-ref checks only. Runtime, browser, hosted
CI, production and independent approval were not verified. Reverting this
document changes no operational state. The next safe implementation is the
private Stage 4 review source, not a dashboard approval endpoint.
