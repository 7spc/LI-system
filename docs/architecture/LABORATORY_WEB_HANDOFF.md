# BR-005 · Registration through first workspace access

This is a disabled local pilot for fictional laboratories on the disposable PostgreSQL and Laravel stack. It adds no production grants or mail. A request is separate from an active membership. The platform reviewer cannot sign in as the manager.

## Running and testing

Use the Windows launcher or run the native steps in local-dev/README.md. The laboratory verification job runs the following from the repository root with the locked test dependencies and Chromium installed.

    python3 -B tests/verification/laboratory-approval/rehearse.py --upgrade --restore --browser

The local browser test starts a separate database and two host-loopback ports. It submits the Arabic form, verifies the protected inbox, switches from platform review to new manager enrollment, signs in again with a new MFA code and opens the named laboratory. The pilot test checks two memberships, rejection with no ticket, a stopped pilot, CSRF, and realm separation. The service tests and the restored-cluster test remain in place.

## Impact and acceptance

- BR-005. Only the testing database with mail in memory, explicit pilot flags, separated web realms and local browser hosts can use the form. The web role only inserts queue fields. A keyed email tag deduplicates requests without an account-existence response. Names are 3–80 characters. Sealed contact data binds the request ID, name and fictional address. No real addresses, reviewer IDs, tier, organization IDs or roles from the form.
- BR-006 to BR-008. Only the reviewer can select the plan. The existing immutable approval, evidence and activation checks decide the start date. The submission is never an entitlement.
- The separate disposable issuer collects the oldest pending request under row lock and commits before using the in-memory transport. An operator inbox refresh collects one pending message. Up to 25 mail items per disposable session are supported. If a proof expires or capture becomes ambiguous, restart the disposable session. No proof reissue, external delivery or background mail job.
- A reviewed candidate includes the submitted lab name. Rejecting requires fresh MFA, one fixed reason and the same actor, epoch and revision checks. The decision appends a terminal evidence revision and a separate immutable rejection record under the case lock. It cannot overwrite a prior approval. The inbox shows a rejection reason when the operator requests setup.
- BR-013/014. The activation link intentionally returns to sign-in. Only after password and MFA does the directory use current memberships. One eligible lab opens directly. Multiple labs require a choice. The target workspace always rechecks existing tenant permissions. Ordinary login, invitation links and the default manual chooser remain compatible.
- The disposable runtime gets limited grants in browser-grants.sql only. Its web process receives no fixture database credentials. Deployment roles, ownership, issuer verification, national geography, provider delivery, session durability, clinical workloads and release gates remain separate work.
- Rollback consists of stopping the local runner or disabling the intake and chooser flags, then withdrawing the additional test grants in that test environment. Preserve intake and decision records on any persistent database. The additive migration intentionally refuses a destructive down step. Check exact revision CI, restore output and independent review before integration. Capacity, physical devices and external email are not covered.
