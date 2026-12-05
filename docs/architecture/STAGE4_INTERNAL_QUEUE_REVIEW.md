# Stage 4: internal staging review queue gate

**Status: design for review; not runtime authorization.** Main baseline `63450eb0bd5f2a74ab42d697a131ac2cc69215ac`.
Scope: BR-005, BR-013–016 and BR-018–024 in [ADR 0004](../decisions/0004-unified-platform-foundation.md).

## What exists and what does not

The platform dashboard already requires the platform realm and verified MFA.
Its main-branch route serves a shell and intentionally does not disclose
applications. The existing Audit service writes the event, actor and optional
target to the application database. It is not a registration-queue permission.
[Draft #55](https://github.com/7spc/LI-system/pull/55) proves a read-only bridge
in a disposable PostgreSQL/PHP test harness, not a deployed implementation.
[PR #52](https://github.com/7spc/LI-system/pull/52) is unmerged, partial
reference work, not permission to seed or use a national directory.

## Recommended first candidate

One non-public, read-only dashboard panel displaying synthetic requests seeded
by an authorized operator in an isolated staging database. No public signup,
mail, applicant accounts, review decisions, plan activation, clinical records
or billing. Do not reuse the invitation or account recovery path. Full-loss
super-admin recovery is deferred at the owner's direction, not waived for
production.

For this candidate, use only the documented Diyala → Jalawla → Al-Saadiya
chain from the [Ministry of Planning announcement](https://mop.gov.iq/archives/36762).
An owner-appointed geography reviewer must confirm that this evidence is
acceptable for the synthetic staging boundary and approve the immutable ID
mapping; the rest of Iraq remains out of scope. Use authoritative foreign keys
when an approved subset is available. Do not silently onboard an unmapped label
or change the IDs. No real applicant should be entered.

## Owner direction: super-admin-only pilot scope

On 2026-12-05 the owner directed continuation after the immediate proposal to
limit the pilot list to the super admin only. Record this as direction for the
permission design, not approval to publish, alter roles, or enable staging.
A request must have the existing authenticated platform realm, verified MFA,
and the active server-side `super_admin` assignment. Bind the dedicated
queue-read permission only to that role in this pilot; do not infer it from
the dashboard route, a client role claim, email, regular lab admin, or any
other platform role. Revalidate the permission on every page. Adding other
roles is out of scope. The list cannot edit or decide applications.

## Authorization and data boundary to review

- Retain the existing identity, platform realm, verified MFA, session fences
  and throttling. In addition, require the explicitly reviewed queue-read
  permission. Require staging to be network-restricted, use separate
  database credentials, and fail closed if the environment is unapproved or
  the feature flag is absent. Do not make a production override available.
- The application runtime uses a dedicated read credential limited to a
  projection of verified, pending synthetic cases. Show the stable application
  reference, lab label, approved location and pending-review state only. No
  contact, proof, licence or private decision fields. Do not grant a base-table
  read, write, unrestricted platform data, database owner or RLS bypass.
- Stable ordering by verification timestamp plus application ULID. Cap any
  page at 50, use a short-lived purpose-bound cursor scoped to the authorized
  actor and environment, reauthorize each page, and do not expose an unbounded
  export or totals. Treat bad or stale cursors as generic client errors.
- Record one redacted access event per authorized page (including a valid
  empty queue), committed before rendering. Record actor and timestamp only
  plus a non-PII event type; omit applicant IDs, cursor, search values and
  proof data. If the reader or audit write fails, show a generic unavailable
  panel with no queue payload. Send private/no-store headers.

## Exact local handoff evidence

The [verification commit](https://github.com/7spc/LI-system/commit/5a89781c22af7627075c9d6632e6a3b61be931bf) on
draft #55 passed 95 assertions and four PostgreSQL restart checks. A real
Laravel dashboard request displayed 51 synthetic records across two pages,
including a tied time at the boundary. The opt-in harness proved a current
super-admin could read and record an audit per page, and that completed
MFA did not give a laboratory administrator or ordinary account queue access.
Invalid and expired tokens, and a token opened by a different reviewer in
a separate browser session, were denied through the test bridge. The out-of-environment and operational gateway controls are
still design requirements, not deployment evidence.

Review only this staging proposal and the exact local evidence; do not
approve production or infer nationwide geography. The first enabling
decision must identify an isolated Laravel staging target and confirm the
independent data/identity reviewer. If neither is available, keep the
verification branch as the last tested state; no extra local repetitions
can prove the hosted controls.

## Gate and evidence matrix

| Decision or evidence before runtime enablement | Current status |
|---|---|
| Approved staging owner, isolated environment, separate storage and named reviewers | Open; repository records a proposed Keycloak staging template, not a running Laravel staging pilot |
| Scope and mapping approved for one synthetic Diyala reference chain; national catalog not claimed | Ministry announcement located; project approval and staging mapping verification open |
| Relevant identity/session transition and queue-read design independently reviewed; existing production gates remain | Main post-merge checks and #55 rehearsal are evidence, not staging approval |
| Exact staging candidate: correct MFA reviewer sees one verified row; guest, ordinary role, password-only or revoked session do not; cursor misuse denied; audit failure never renders data; no mail | Planned; not run on staging |
| Verify false/off removes the panel without altering existing dashboard flows; data remains isolated and no schema rollback is required to disable | Planned; not run on staging |

A staging operator must identify the environment by a non-secret name or
internal URL and provide evidence of its access boundary, distinct database
and role grants, disabled mail and no production or clinical data. A GitHub
environment or Compose template alone is not proof of an isolated running app.
No credentials belong in review comments or this document.

Proceed in order: record the dependency approvals on this design, implement
the narrow read boundary on an approved base and review it, run the matrix
against synthetic staging data, then obtain separate authorization to enable
the panel. If any prerequisite fails, leave it off. Rollback disables the
panel first, then revokes the dedicated read role after draining in-flight
requests; do not drop records, grant additional roles, or alter production.

**Verification here:** documents only. No schema, grant, code, hosted job
triggered deliberately, mail, merge, or deployment.
