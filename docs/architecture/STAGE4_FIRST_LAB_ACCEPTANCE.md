# First laboratory in the review queue

Status: acceptance contract and synthetic rehearsal only. No application route,
database migration, mail, deployment flag, or operational registration is added.

## First acceptance target

- Submit a laboratory's display name, applicant name, email, and a governorate →
  district → subdistrict from a single current reference hierarchy. Do not collect
  licences, identity files, clinical data, or initial payment. The reviewer
  verifies the licence and applicant authority separately at a later stage.
- Store the application privately while email confirmation is outstanding. A
  successfully verified single-use proof moves the exact application to
  `pending_review`. No ordinary or elevated account, laboratory tenant,
  membership, decision, entitlement or subscription is created in this slice.
- An authorized platform reviewer with MFA can see one queue summary: application
  ID, lab name, governorate and status. Do not expose contact email in the list.
  Apply a bounded cursor and an audited read service before connecting the real
  queue; the existing operator route is not by itself an approval for new reads.
- Repeated confirmation must not create another row. Missing, retired or
  mismatched geography must not enter the queue. Failures do not disclose account
  existence. Do not use the existing invitation or password recovery flows as
  registration proof; they have separate identity and authorization semantics.

## Evidence and next release gates

Local reference model: `node --test tests/verification/stage4-first-lab-contract.test.mjs`.
Synthetic model covers six acceptance cases: unconfirmed invisibility; confirmed
visibility/no entitlements; invalid geography; failed or expired proof; restricted
reviewer access; and a minimal intake field list. This is not executable evidence
for Laravel, PostgreSQL, actual email verification, or the dashboard.

The existing geography schema on main is not a current national directory. The
[geography proposal](https://github.com/7spc/LI-system/pull/52) contains a helpful
partial catalog, and the historical reconciliation must not be imported as
present-day authoritative data. The 2024–2025 abstract chapter link did not return
the PDF during this check; no current lower-level expansion was verified. Verify
the applicable dataset and its release date and preserve stable internal IDs.
Until then use synthetic locations only; geography is not implicitly approved.

Before moving to registration runtime on a separate reviewable branch:
1. Review the restricted applicant store, registration-specific single-use email
   proof/outbox, and audited review projection. Bind proof to the application and
   expiry; plan concurrent redeem/replay and transaction rollback tests.
2. Resolve owner policy on duplicate-facility handling and rejected-record
   retention before exposing that workflow externally. A manual hold on matching
   verified issuing authority + licence reference is a recommendation, not an
   implemented or approved rule. Do not collect the licence in the first form.
3. Test the real isolated Web → DB → email proof → protected queue sequence and
   review authorization, abuse limits, PII handling, and index evidence. This
   slice stops before an approval decision, activation, billing, or production.

Full-loss Super Admin recovery is deferred per owner direction; deferral does
not alter protections or constitute production approval.
