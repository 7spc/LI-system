# LIS M2 · First manager workspace increment

Base b6af497ab125ccbda8e6469fb057c5629654c295 on config/monthly-app-booking-slots. Email domain and provider activation deferred by owner. No change to v16 email behavior. Execution deferred by owner. All v17 checks NOT RUN.

## Scope

The local manager workspace links to /laboratory/{organization}/lis-demo. The two M2 exercises are independent. One records a choice among 60 numbered simulations, prevents duplicate choices in that lab, and searches by display label or demo code. The other contains 12 fixed catalog labels. Every price, estimated turnaround or availability change appends a revision. The interface shows the latest five and retains older revisions. An omitted price has no default. No clinical prices, reference intervals, laboratory techniques, patient identity, result values, orders or billing are supplied. Do not treat the simulation codes as unique patient numbers. No demographic fields, identifiers, cross-laboratory sharing or clinical access granted.

## Boundaries and impact

LisDemoController requires a testing loopback session and the exact disposable database. The authenticated organization realm, session epoch, manager policy, active term and organization authorization are rechecked inside TenantAccess. A current MFA step-up timestamp is required for changes. This is independent of the platform login policy. Only a laboratory manager can open the page. New staff permissions are outside this change. The pilot SQL file is applied by local-dev/run.py on new and reused instances. Two isolated simulation tables have forced row policies and column-scoped inserts. Organization context is transaction-local, and role checks occur in the application. The database policy alone does not authenticate a manager. Review IAM and isolation before a protected merge. Demo view and write audit events omit names, fees and selection values.

## Acceptance backlog

- PAT-001 and CAT-001 rehearsal only. Browser source in local-dev/inbox-smoke.cjs covers manager navigation, duplicate selection, invalid input, stale save and search. Use the existing isolated browser runner later. CHECK-INTAKE.cmd alone does not exercise the new screen.
- Exercise staff, deputy, platform, wrong-lab and revoked membership denials. Check subscription expiry, step-up expiry, missing CSRF, simultaneous writes and stale versions. Force an audit failure and ensure rollback. Check RLS with no tenant context. Verify keyboard and mobile layouts, Arabic digits and no-store.
- Save two different prices for the same catalog item in separate labs. Restart the disposable volume and verify the latest values and history independently. Confirm a paused item remains visible to its manager and that duplicate submissions cannot create a second scenario.
- For rollback stop the sandbox and restore the earlier application against a separate cold copy. Preserve the audit and existing volume. No production database migration or CI change.
- Pending S0 and ADR 0002 review before real patient data schema. Remaining M2 work includes identity and duplicate adjudication, scoped permissions, versioned definitions and reviewed units. No readiness claim for M3.
