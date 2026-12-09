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
