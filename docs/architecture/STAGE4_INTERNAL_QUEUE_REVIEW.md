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
| Scope and mapping approved for one synthetic Diyala reference chain; national catalog not claimed | Source and pinned repository IDs reconciled below; owner approved synthetic local mapping only. Runtime catalog verification remains open |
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

## 2026-12-05 — Readiness review and next local candidate

**Decision: no-go for enabling a runtime queue now.** The project owner reports
that no separate staging service is available. The engineering review below
is not an independent approval. Use the existing disposable loopback harness
for evidence; do not require the owner to buy hosting or queue another
repeat of the same local test. A future candidate may be validated in a
separately started, local, synthetic Laravel environment only if the
repository's dependency reviewers accept that target. It is not a hosted
staging or production pass.

| Source review finding | Necessary evidence before a runtime review can close it |
|---|---|
| The staging checks in the rehearsal protect test setup; no application environment/enablement boundary exists. | Show the normal app omits the panel on off, missing and mismatched settings. Demonstrate isolated credentials/storage and loopback or a verified internal network, and no external mail. A GitHub environment label, APP_ENV alone, or test flag is insufficient. |
| The PostgreSQL fixture projection implements only the synthetic cases, with fixed location checks and no foreign keys to an authoritative catalog. The view-only login intentionally cannot see contact or proof fields. | Review the one-chain internal ID mapping and ownership, foreign-key design and minimum grants. Capture evidence from the candidate catalog without contact values. Retain stable IDs; do not copy the fixture schema into runtime. No nationwide dependency is claimed satisfied. |
| The staging permission is narrower than being able to open the dashboard. The rehearsal rechecks identity and role, but does not establish a deployed queue-read permission or an in-flight revocation barrier. | In a candidate app, prove an active eligible role and permission must both hold at authorization time. Verify an already-issued page link fails after revoke/sign-out, and document the boundary for reads already admitted during a coordinated cutover. No waiver for broader Stage 3 protections. |
| The local link carries an opaque paging cursor in the query string. No-store and referrer policy do not stop infrastructure logs from capturing the URL. | Prove request logs and traces do not capture cursor values, or choose a reviewed transport that keeps them out of the URL. Do not copy production/test keys between environments. Use captured synthetic evidence only. |
| The fixture's audit check gates HTML rendering, and no applicant identifiers are written to the queue-read audit event. That is not evidence for deployed auditing and worker behavior. | Verify once-per-page redacted actor event and failure behavior at the deployed entry point; record generic availability response without applicant fields, no queue on failure, and no mail, activation or decisions. |

The next approval packet needs only: (1) confirm whether isolated local
validation is accepted for this non-public, synthetic candidate and approve
the one-chain mapping, and (2) record independent authorization review of
the read path. Implement only on an approved base after applicable gates
clear; then test the actual runtime entry point, not a PHPUnit-only
composer, with the enable flag initially off. Existing hosted CI does
not run the opt-in harness. No change to the release boundary or to the
deferred full-loss recovery item.

## 2026-12-05 — Diyala mapping reconciliation for review

Source check passed for this one chain. The [Ministry of Planning notice
dated 2026-02-23](https://mop.gov.iq/archives/36762) announces the creation of
Jalawla district in Diyala, code 21101, and lists Al-Saadiya as its
subdistrict, code 21102. No later change surfaced in the limited check of
the Ministry's indexed announcements, which does not prove there has been
no later order. The notice does not provide a separate governorate code.
The notice date is not an independently verified effective date.

| Level and parent | Announced code | Existing LI-System key | Existing LI-System ULID |
|---|---|---|---|
| Diyala governorate in Iraq | Not stated in this notice | `LI-IQ-DIYALA` | `01KB0000000000000000000006` |
| Jalawla district → Diyala | `21101` | `LI-IQ-DIYALA-JALAWLA` | `01KB0000000000000000000201` |
| Al-Saadiya subdistrict → Jalawla | `21102` | `LI-IQ-DIYALA-SAADIYA` | `01KB0000000000000000000202` |

Checked against the pinned [#52 governorate seed](https://github.com/7spc/LI-system/blob/0ba979a6b8c0a7b97329631914a49a43174eb0b0/backend/database/migrations/2026_11_24_000002_seed_iraq_governorates.php),
[Ministry hierarchy migration](https://github.com/7spc/LI-system/blob/0ba979a6b8c0a7b97329631914a49a43174eb0b0/backend/database/migrations/2026_11_24_000004_seed_ministry_geography_updates.php)
and [change register](https://github.com/7spc/LI-system/blob/0ba979a6b8c0a7b97329631914a49a43174eb0b0/docs/data/iraq-geography-change-register-2026-11-24.json),
then compared all three internal IDs to the pinned [#55 rehearsal schema](https://github.com/7spc/LI-system/blob/5a89781c22af7627075c9d6632e6a3b61be931bf/tests/verification/stage4-persistence/001-applications.sql).
All three match. Current LI keys and ULIDs are application identifiers,
not Ministry codes. Historical aliases in the change register must not
silently substitute for the current hierarchy. #52 is unmerged; this check
does not assert that the rows already exist on main.

**Owner decision (2026-12-05):** the owner confirmed the three reviewed
identifiers exclusively for the synthetic local pilot. This approves the
mapping only, not hosted staging, national coverage, a runtime migration,
or a release. Its read-only catalog preflight must verify exactly one match
for the complete country → governorate → district → subdistrict parent
chain, including the internal IDs, codes and exact provenance. Any missing
or conflicting reference keeps the panel off; do not overwrite, re-parent,
invent IDs or import the national proposal. Independent authorization review is still required. Database preflight
and application tests were not run in this documentation change.

### Local read-only preflight evidence

The later [verification commit](https://github.com/7spc/LI-system/commit/a8fd24931fe4f778477b0bad3897ca57c2cb3476)
on draft #55 passed 104 assertions and four restart checks. Under the
restricted Laravel test role, the rehearsal now checks the full catalog
join and exact metadata before any queue read or success audit; display
labels come from the matched row. A missing catalog, wrong parent and wrong
provenance prevent display. The last two cases use an already verified
synthetic application. Restoring the approved fixture restores access to the
existing authorized reviewer. This does not close the independent
authorization review, enable a runtime slot, or prove hosted controls.
