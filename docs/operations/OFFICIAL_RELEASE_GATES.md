# LI-System: functional work and release gates

Snapshot: 2026-12-09; main checked at `801c931e8163651f87ed2f67bc1839f3ad9f71a7`.
The protected Codespaces demo exercised authentication and the dashboard shell.
It did not enable the registration pilot, connect all dashboard cards, or
release an app. Production is out of scope for this increment.

## Functionality sequence

| Order | Area | What exists and what is still required |
| --- | --- | --- |
| 1 | Laboratory application to manager activation | Main contains default-off confirmation/review/approval. [Draft #65](https://github.com/7spc/LI-system/pull/65) assembles both manager activation paths. Verify on the exact integrated revision, including protected Sandbox delivery and reviewed grants; keep live mail off. |
| 2 | Laboratory workspace and local staff | Initial-admin provisioning, staff invitations and membership revocation exist at the API layer. This branch adds the protected laboratory workspace entry. The follow-up draft implements a synthetic-only personal lab chooser. Remaining: staff management UI, delegated-admin permissions without account creation, and server enforcement of one shared entitlement and expiry. |
| 3 | Super Admin dashboard data | Authentication and selected actions work; platform metrics, cross-system directory, plans/quotas/expiry, and audited operational reports still need bounded authorized data reads. Never use a broad runtime grant to populate a card. |
| 4 | Laboratory and patient product | Build patient registry, test catalog, orders/specimens and approved results first; add the patient-only mobile client after its identity and access boundary is verified. Public marketing for other services does not implement their workflows; pharmacy and doctor workflows stay deferred. |

Each increment needs the existing realm, MFA, tenant, audit and rollback controls.
Use synthetic data only. Prices, automatic billing, clinical rules and retention
are not invented by implementation. Total-factor-loss Super Admin recovery
remains deferred; it is not part of this plan.

## Before the official release

- Settle scope: a bounded non-clinical internal pilot is not the full clinical and patient release.
- Verify authorised licence issuers/formats and current geography for admitted locations; nationwide signup requires the authoritative complete hierarchy.
- Select and authorize the release host and exact version; verify HTTPS and PostgreSQL TLS, separate minimal roles, backup restoration, monitored rollback, workers, and private logs.
- Pass exact-revision CI, independent access/privacy review, mobile and desktop E2E, and synthetic isolation, restore and load checks. Real clinical use requires separate clinical and privacy sign-off.
- No production rollout, real patient data, or live mail without explicit authorization.

## This increment: workspace entry (BR-009/010 groundwork, BR-013/014 isolation)

The account page opens a server-rendered read-only laboratory summary. The
invitation success path pre-fills the known organization ID in memory only.
Authorized people returning later can enter the laboratory ID or open the
bookmarked route. The route is available only in local/testing with separated
web realms; existing identity, MFA and `organization.read`/RLS are reused.
It displays only the name and status and is not cacheable. The browser cannot
choose its permission or role. There are no mutations, emails, new grants or
migrations. Database/browser regressions are authored; see the PR checks for
actual results. Roll back by reverting this increment; no data restore needed.

## Follow-up: personal laboratory chooser (synthetic only)

Parent: `e674b0bf89fcd01fd800e1b543af0ab0c06e14ff` (#72). The chooser
returns only active laboratory memberships with the same organization-wide
`organization.read` and enabled module conditions as the workspace. The route
uses the current organization session and MFA. A bounded 25-item cursor page
shows names only, with opaque organization references as links. Opening a lab
runs the existing tenant/RLS guard again. Read-only links and responses are not
cached; no membership data appears in the public HTML.

The PostgreSQL reader is a synthetic rehearsal of a narrow cross-tenant
projection, not authorization to grant cross-tenant access in production.
It sets a fixed search path, uses qualified names and parameterized values,
fences login epoch and user version, and refuses platform identities. It does
not change existing RLS or grant runtime access in migration. The restricted
test runtime gets only schema usage and execute on this specific function in
the disposable fixture; the actor comes only from trusted Laravel session
middleware. The rehearsal uses the disposable owner; a least-privilege
production function owner/actor-binding and rollout require separate review.
Never grant production access based on this design, and do not turn off RLS.

The feature flag is off by default and local/testing only. Missing capability
fails closed. Roll back by disabling the flag, then (in a reviewed environment)
revoking the dedicated execute permission; no clinical or customer rows were
created. Planned evidence: membership isolation, default-off and missing grant,
platform/guest/pre-MFA denial, revoked membership, stable cursor order, and
Chromium navigation into the laboratory workspace. Test execution status
belongs to the exact-head checks.

## Follow-up: active laboratory staff roster

Based on `80a00a94e7d165b68d130bd1b613893c4ef7ab89` (#73 merged).
A laboratory account must have an MFA-verified organization session, tenant
read permission and the existing organization-wide staff invitation
permission. The roster stays in the active tenant transaction and only lists
active staff memberships, returning email as the existing account identifier.
No invite, mutation, owner read, new grants, patients, or cross-tenant result.
Each authorized read is audit recorded without a staff address in the event.
25 entries per page, ordered by membership ID; no directory-wide lookup.
The default-off local/testing workspace gate controls the view; switching it
off removes the roster and chooser. Rollback is an application revert only.
HTTP negative/visibility/audit cases and real-browser navigation have been
added; confirm exact-head outcomes separately. Staff mutations are the next
slice, not part of roster approval.

## Follow-up: local laboratory staff revocation

The staff roster can request access revocation for active ordinary staff.
The server rechecks the workspace flag, organization realm, current MFA,
explicit confirmation and tenant permissions. It denies admin, self, mixed
roles and cross-laboratory targets. Repeated submissions do not create
duplicate audit records. The change suspends the target membership only
in the authorized laboratory; it does not delete the identity. The existing
API contract is retained. No external message is sent. Feature-off removes
this UI without reversing already audited membership changes.
HTTP regression source covers authorization, CSRF, stale MFA, audit,
duplicate submission, and removing access from the employee's session.
Exact-head CI and independent review are required before merge. Staff
invitation UI and real delivery remain separate.

## Follow-up: synthetic staff invitation form

The lab roster offers an explicitly labeled rehearsal with latest MFA and
CSRF, existing lab read and invite permissions and a separate default-off
local/testing flag. Only an example.invalid recipient and the staff role
are allowed. The operation creates a synthetic invitation record and one
audit event without an outbox item, token disclosure or usable setup link.
A repeated pending rehearsal conflicts without invalidating an existing
invitation. Tests cover the flag, other actors, stale MFA, invalid address,
role escalation, confirmation redirect and no outbox writes. Real invitation
delivery and acceptance from this screen are not enabled. The disposable
Chromium job explicitly enables the rehearsal flag, tests mobile form
validation and submission, and checks that a successful rehearsal does not
show an active membership. The HTTP PostgreSQL test separately checks that
no outbox item exists.
