# LI-System: functional work and release gates

Snapshot: 2026-12-09; main checked at `801c931e8163651f87ed2f67bc1839f3ad9f71a7`.
The protected Codespaces demo exercised authentication and the dashboard shell.
It did not enable the registration pilot, connect all dashboard cards, or
release an app. Production is out of scope for this increment.

## Functionality sequence

| Order | Area | What exists and what is still required |
| --- | --- | --- |
| 1 | Laboratory application to manager activation | Main contains default-off confirmation/review/approval. [Draft #65](https://github.com/7spc/LI-system/pull/65) assembles both manager activation paths. Verify on the exact integrated revision, including protected Sandbox delivery and reviewed grants; keep live mail off. |
| 2 | Laboratory workspace and local staff | Initial-admin provisioning, staff invitations and membership revocation exist at the API layer. This branch adds the protected laboratory workspace entry. Remaining: existing lab selection without entering an ID, staff management UI, delegated-admin permissions without account creation, and server enforcement of one shared entitlement and expiry. |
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
