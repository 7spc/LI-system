# Platform dashboard · isolated web pilot

2026-12-17. Parent ea2be98062d4418f4a42ea562a9e8bcdeccab0c0. BR-001/002, BR-005, BR-006–008, BR-011, BR-015/016, BR-018–028, OPS-002. Administrative presentation, not a production directory.

## Acceptance and impact checklist

- [x] Replace the long page with keyboard accessible overview, queue, laboratory and plan lists, analytics, scenario, activity and account screens. Reuse the separate invitation, no-script queue, evidence, MFA, decision and session boundaries. The dashboard does not approve, reject, renew subscriptions, issue credentials or alter roles.
- [x] Use local Bootstrap RTL, IBM Plex Sans Arabic under OFL, external same-origin modules and CSS, native controls, logical sizing, visible focus, reduced motion, Baghdad dates, Arabic and English dashboard navigation. Account and approval transactions remain Arabic. No public link or native admin client. See [asset sources](../../backend/public/identity/ASSETS.md).
- [x] Keep all data out of the shell except existing current actor email and session forms. A read requires an existing platform session, verified MFA and the isolated web pilot. Use a dedicated opt-in LABORATORY_DASHBOARD_PILOT_ENABLED which defaults off. Only the disposable harness sets the flag and installs the reader. No production role, migration, billing, webhook, real location or patient changes.
- [x] Own the read in Registration. Reuse the reviewer fence. Document rollback, failure behavior, query bounds, integration and negative tests below. No new app package dependencies.

## Internal browser contract

GET /api/v1/platform/dashboard takes no inputs and returns same-origin no-store JSON. The Laravel identity limit applies. Reject guest or invalidated session (401), ordinary realm or missing MFA (403), unavailable pilot/host (404), unexpected inputs (422), throttled requests (429) and failed query or audit (503). The client clears stale results on error, offers a retry, and sends expired sessions to platform sign-in. It refreshes about every 30 seconds while visible and recently used, avoiding overlapping reads, forms and inactive sessions. Only locale, theme and the collapsed rail persist locally. No external service.

- rows contains at most 25 current, confirmed web submissions in submission order. Each exposes an opaque application id, name, province, district, phase (review, held, approved, active), verified flag, nullable tier and term, submitted and nullable started UNIX seconds. Read the current linked email challenge. Suppress withdrawn, rejected, unconfirmed and unrelated non-web cases. The existing audited queue still serves non-web pilot cases. A valid current approval and matching activation receipt are both required to count an activation. A receipt does not establish current service rights or expiry.
- events contains at most 15 allowlisted activity names and UNIX times for this actor only. No target, account, contact, credential, organization or evidence references. This recent activity is a subset of the audit trail.
- asOf is the database statement time in UNIX seconds. Summaries and filtering run in memory over the bounded projection. Current summaries never authorize writes. A click on a review link goes to the original live permission, evidence and MFA checks.
- Revenue is an interactive scenario (monthly new activations multiplied by an unsaved amount), with no prices or payments inferred. The illustrative map keeps unmapped test geography separate. No administrative data is seeded from the illustration. Pharmacies, clinics, slot usage, recommendations and paid billing require separate reviewed data sources.

## Safety, verification and rollback

The browser fixture uses a fixed search path, qualified names, loopback host and database checks, actor security version, role and epoch locks, a two-second local statement timeout, one bounded call, a partial per-actor time index and an audit insert in the same transaction. No table read grant for the web role. The disposable function owner and server-supplied actor are trusted only on this fixture. Polls add redacted read events, never raw application IDs. No idempotent writes, caching, or export of private rows. Dynamic names and filters use text nodes. Failed reads must not display cached data.

Use npm test, npm run test:api-client, npm run test:native-auth, python scripts/quality_gate.py --strict and python3 -B tests/verification/laboratory-approval/rehearse.py --upgrade --restore --browser with locked dependencies. The real browser and PostgreSQL jobs cover disabled/forwarded, role/MFA denial, unconfirmed, pending, rejected and activated data, no-store, minimal fields, search, charts, mobile, locale and reset. See the exact PR revision checks for outcomes. Run the existing foundation job for PHPStan, audit, session, tenant and identity tests. Windows device validation, screen reader review, representative load and production security review remain open.

To roll back, turn off LABORATORY_DASHBOARD_PILOT_ENABLED, restart the local service and revert the presentation if needed. The previous protected manual queue remains available when enabled. Preserve all audit and evidence history. Deployment grants, physical devices, pricing, complete geographic indexing, comprehensive audit access and clinical workflows are outside this pilot.
