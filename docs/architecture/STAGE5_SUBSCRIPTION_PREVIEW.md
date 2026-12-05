# Stage 5 — synthetic subscription decision preview

Companion to [the approved subscription start rule](SUBSCRIPTION_RANKING_REQUIREMENTS.md#2026-12-01--initial-subscription-effective-date)
and the [local Stage 4 candidate](https://github.com/7spc/LI-system/pull/57).
This is a standalone RTL decision-flow mockup, not an administrative route,
a payment surface or an authorization boundary. It is intentionally not
linked from the actual dashboard, landing, native clients or production assets.

The reviewer confirms the two separate checks (licence and applicant authority)
and chooses one of five proposed tiers with a monthly or yearly term. The
preview moves from review to approved pending setup without a start time.
A separate simulation marks password setup and MFA, then records the first
successful activation time; a retry does not move it. Dates display in
Baghdad time. Reset and reload do not preserve synthetic state. There are no
network requests, imports, secrets, users, storage, plan prices, quotas,
suspensions, automatic payment or entitlement changes.

Open `tests/verification/stage5-subscription-preview/index.html` locally.
Verification:
- `node --test tests/verification/stage5-subscription-preview/preview.test.cjs`
  passed all seven cases.
- With the locked browser tools installed in `backend/tests/browser`,
  `node backend/tests/browser/stage5-preview.cjs` passed on local Chromium
  at 320, 375 and 1440 px: layout, required fields, both terms, pending setup,
  activation and unchanged retry clock, reset and no network.
- No Laravel, database, billing, hosted staging or production flow was changed
  or tested here. Removing the preview files reverts the work.

A separate implementation still needs an approved, versioned plan/term
contract, audit and exactly-once effective-start invariants, deployment
and identity gates, and formal review before binding to real controls.
