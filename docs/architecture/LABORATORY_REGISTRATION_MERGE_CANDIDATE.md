# BR-005 laboratory registration pilot: merge-review boundary

Candidate chain: `main` after storage-only #63 → default-off queue
`500cf29b81ff0e76c7888e625abbd04fd44023c5` → synthetic intake and confirmation
`ede9cf85703c04182e3cd2dca6c960029ed36bc5` → this approval increment.
This is a bounded merge candidate for local/testing behavior, not a release
candidate for real applications.

## Approval contract
The actual Laravel platform dashboard opens an Arabic case decision page.
Read access is session/realm/MFA checked and audit logged; no identity,
contact information or raw evidence reference is rendered. A candidate whose
evidence is incomplete or marked as a duplicate hold cannot be approved.
A stale recorded approval must be formally invalidated before a new decision.

The POST binds to the exact current evidence version and selected tier/term.
It requires a fresh, unused authenticator code and CSRF, and takes its own
database mode, operator, role and case locks. Ledger constraints independently
check the current immutable evidence and decision history. The MFA code is
consumed before writing approval, including if the decision later fails, to
prevent replay. An accepted decision records reviewer, case, revision, tier and
term in the immutable ledger. It does not create an organization, actor,
entitlement, signup link, or effective subscription date.

## Rollout and review checklist
- Three separate flags remain off and are restricted to local/testing.
  No permanent runtime grants, live data, staging changes, provider delivery
  or public intake. Only disposable tests grant the narrow functions.
- Turn off the pilot flags and revoke the isolated grants on rollback. Leave
  append-only evidence and decisions intact. Function migrations do not need
  to be removed to stop the feature.
- Review SQL lock order and the boundary from Laravel MFA to the definer.
  Production would need a separately reviewed owner and caller role; the
  pilot's execute grant assumes a trusted HTTP runtime. Do not turn it into
  a default grant for all deployments.
- The test owner records separate synthetic licence, applicant-authority and
  duplicate-check evidence. A real evidence authoring/reconciliation workflow,
  authoritative locality coverage, manager activation and final end-to-end
  release tests remain separate. This candidate approves only already verified
  evidence. It never treats email confirmation alone as approval.
- Merge requires independently documented code-owner approval and all required
  checks on the candidate. Do not self-approve or bypass main protection.
