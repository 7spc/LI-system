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

## 2026-12-05 — Narrow Diyala integration rehearsal

Iraq's Ministry of Planning [announced on 23 February 2026](https://mop.gov.iq/archives/36762)
that Jalawla is a district in Diyala (administrative code 21101) with Al-Saadiya
subdistrict assigned 21102. Only this one parent chain is included in the
disposable fixture. These are the codes stated by that announcement, not a
nationwide directory, an independent update check, or a proposal to replace
the project's stable reference IDs.

`backend/tests/Feature/Stage4DiyalaPilotTest.php` registers three HTTP routes
inside PHPUnit only. It uses the existing PostgreSQL geography tables,
a connection-scoped temporary application table, the real platform login,
realm checks, MFA and an isolated Arabic queue view styled with the existing
dashboard stylesheet. Email goes to the Laravel in-memory transport and only
to an `.example.test` fixture. The temporary proof is hashed at rest, expires,
and is consumed atomically on the first confirmation in the rehearsal. No
production flow or delivery guarantees are inferred from the fixture.

**Local result:** PHP 8.4.28 / PostgreSQL 17.12 with separate owner and restricted
`li_app`. `vendor/bin/phpunit --filter verified_diyala_application` passed
one end-to-end HTTP rehearsal with 32 assertions: guest and password-only queue
deny, wrong parent denial, duplicate submission and proof replay protection,
no row before confirmation, one redacted queue entry afterwards, and no new
applicant IAM user, organization, or membership. The visible queue is the
fixture, not the ordinary `/platform/dashboard` production page. No live data,
SMTP/provider calls, approvals, role grants, new runtime permissions, or
schema migration are added. The test does not establish concurrent delivery,
real proof lifecycle, or national geographic completeness.

## 2026-12-05 — Dashboard and decision rehearsal

The same synthetic PostgreSQL fixture now renders in the real
`/platform/dashboard` registration section, using its existing protected
route. The Blade slot requires Laravel's testing environment and a fixture
collection only provided by a PHPUnit view composer. Staging/production
and ordinary application requests keep the existing unconnected queue.

The test-only review screen exercises the approved plan: after email proof
and a fresh MFA step-up, an approval records synthetic licence issuer,
licence and authority references, a test tier and monthly/yearly term. It
leaves the case approved awaiting setup. A rejection requires a reason.
Both record the reviewer and time and write one redacted audit event in the
same transaction as the state change. Decisions are terminal in the fixture:
a repeat is refused and an already decided application leaves the pending
queue. There is no account activation, commercial entitlement, approval mail
or production role/permission change. Duplicate facility and retention
policy remain unresolved; no real registration or decision routes exist.

**Local result:** PHP 8.4.28 and isolated PostgreSQL 17.12 using restricted
`li_app`: three tests / 123 assertions for the existing dashboard boundary
and both complete synthetic decisions. Included missing proof/reason, missing
CSRF, stale MFA, repeat decision, one audit event, PII-free queue and no new
applicant account/organization/membership. This does not establish full
production security, capability, or launch readiness.

## 2026-12-05 — Activation clock acceptance after the review decision

The activation-clock fixture is a separate PostgreSQL rehearsal using temporary
tables. It begins with the same `approved_pending_setup` state reached in the
review trial, but does not attach a real setup URL, issue real email, create an
IAM user or grant, provision an organization or enable a real subscription.

- Only an unexpired, application-bound setup proof in the approved state
  exchanges once for a short-lived setup context. Rejected, stale and mismatched
  proof never gets a setup context.
- In the fixture, Laravel hashes the password, encrypts the enrolled factor, and
  checks the password and authenticator code. Before both pass, no entitlement
  exists. The transaction records activation and one term starting at that
  instant (not the review decision or password setup) with the selected plan.
- The transaction consumes setup authority, clears the synthetic credential
  data, and a repeated attempt cannot move the start date or add an entitlement.
  The monthly and yearly samples use ordinary UTC dates; month-end/leap-day,
  financial adjustments, renewals, production provisioning, recovery, and
  concurrent browser and queue flows are not covered.
- Actual cross-tenant permissions, approved directory scope, facility duplicate
  decisions, applicant retention, data integration and operational activation
  gates still require review. For a matching verified licence/issuer, recommend
  holding for manual reconciliation rather than automatic approval or rejection.

**Local verification:** PHP 8.4.28, disposable PostgreSQL 17.12, restricted
`li_app`: five focused tests and 183 assertions passed, including both clock
tests plus the preceding dashboard/review checks. No live account or
subscription was created.

## 2026-12-05 — Duplicate licence hold confirmed by the owner

Separate submissions retain their own ULIDs. In the isolated decision fixture,
an exact licence reference and stable issuer key matching an earlier approved
application put the second case into `duplicate_review`. It stays visible on
the protected review queue with a manual-hold label and no approval or rejection
buttons. The first case is unchanged; the held case has no final decision, plan
or term, and emits one distinct audit event. A different verified issuer or
different exact reference is not treated as that same pair. No real issuer
names, licences, organizations, applicants or entitlements are involved.

The fixture uses a transaction-scoped advisory lock and a partial unique index
in the temporary PostgreSQL table. The HTTP rehearsal is sequential and does
not demonstrate multi-connection concurrency or an approved production
constraint. Manual resolution, real issuer-catalog mapping and retention
remain separate. No new application routes, permissions, production tables or
mail are introduced.

**Local verification:** 5 focused PHP/PostgreSQL tests passed (204 assertions).
This includes the first application remaining byte-for-byte unchanged, the
held state and distinct audit event, repeat-decision refusal, and distinct
outcomes for a different issuer or a different exact reference.

## 2026-12-05 — Retention and open-objection rehearsal

The owner approved the pilot rule: 90 days from rejection, no redaction while
an objection remains open, and a non-contact audit summary after redaction.
`tests/verification/stage4-rejected-retention.sql` ran locally on disposable
PostgreSQL 17.12 using a restricted local role and only temporary tables.
All five checkpoints passed: bounded oldest-first batches; exact UTC cutoff
with unrelated/open cases unchanged; clearing identifying fields including
free text and preserving only decision metadata; idempotence and release
after closure; complete rollback. No HTTP endpoint, repair command, worker,
persistent migration or real applicant deletion was added. Concurrency,
archives, production rollout and appeal channels were not verified.

## 2026-12-05 — Database-backed Diyala registration form (fixture only)

The rehearsal now starts from an Arabic HTML form whose governorate, district,
and subdistrict are read from PostgreSQL's existing geography tables, with
their parent relationships verified again on submission. It uses only
Diyala → Jalawla → Al-Saadiya, as announced by the
[Ministry of Planning](https://mop.gov.iq/archives/36762). The fixture reuses the
three stable internal IDs and application codes proposed in #52. It inserts
missing reference rows only in the disposable database; it does not remap any
existing row or import historical candidates.

The test submits the form as an ordinary HTML POST (not only JSON), consumes
the test verification proof from the in-memory mailer, and sees the request
in the protected dashboard. Repeat submissions retain a generic receipt. An
incorrect hierarchy is rejected and a missing pilot reference is not replaced
with a free-text fallback. The UI displays no real identity or licence fields
on the initial form. The form and receipt are registered by PHPUnit only;
there is still no applicant runtime route or live staging deployment.

Local evidence: PHP 8.4.28 and isolated PostgreSQL 17.12 with restricted
`li_app`: PASS, 5 targeted tests / 232 assertions, including approval, hold,
rejection and the activation clock checks. This does not certify the rest of
Diyala or Iraq, production email, activation, or persistence.

## 2026-12-05 — Durable storage rehearsal, separate from Laravel

The HTTP fixture above still uses temporary tables. The versioned
`tests/verification/stage4-persistence/001-applications.sql` adds a separate
persistent PostgreSQL schema **only** in a synthetic local cluster. It uses
one allowlisted Diyala chain and synthetic email addresses, not a national
catalog or contact data. Its intake login can write the minimum fields and
consume a proof; it cannot read contact fields or the review list. The review
login can read a projection of verified cases only, with no contact or proof
fields and no writes. A partial index supports ordering the bounded rehearsal
read by verification time and ULID.

Run `bash tests/verification/stage4-persistence/rehearse.sh` with PostgreSQL
binaries in PATH; the harness starts a fresh loopback cluster with distinct,
generated SCRAM credentials and stops it on exit. The private, stopped
snapshot contains synthetic fixtures only. No existing database is reused.
PostgreSQL 17.12: four checks passed across two server restarts, covering scope
and permission checks, pending-row invisibility after restart, one-time proof
confirmation and exactly one visible pending-review row after the second
restart. No application runtime grant, migration, route, mail or deployment.
To revert, remove the verification files; no application data rolls back.

The database roles are rehearsal roles, not application or web authorization.
The intake SQL is trusted and not an approved proof API. Before any deployed
integration, review narrower mutation contracts, audited and paginated reads,
registration-specific proof delivery, PII/retention controls and the upstream
identity/geography gates. There is no real contact data, restart during a
write, load benchmark or hosted staging validation in this proof. No
super-admin recovery work was done.

## 2026-12-05 — Read-only dashboard bridge in the disposable rehearsal

`bash tests/verification/stage4-persistence/rehearse.sh --dashboard` exercises
the real Laravel `/platform/dashboard` HTTP route using a test-only view
composer. The harness starts its own local PostgreSQL cluster and two
databases; application IAM/audit runs as restricted `li_app`, and the test
queue uses the separately credentialed view-only login. The app's default
role is not granted access to the queue database. Laravel's application route
and middleware are unchanged. The test injects no approval or write control
into the queue: confirmation is a synthetic database step, not an email or
a new endpoint. The authenticated panel shows a verified synthetic record's
lab name, stable reference, approved pilot place and state only.

A successful read commits one `registration.fixture.queue_viewed` audit entry
with the actor and without applicant identifiers before rendering. A forced
audit rejection in the disposable database returns 503 and no queue payload.
Guest, password-only and signed-out requests do not render or record a queue
read. Test evidence: PHP 8.4.28 / PostgreSQL 17.12, 1 PHPUnit test / 41
assertions; four restart-harness checks PASS. The separate SQL-only mode also
remains available. Neither mode is automatically invoked in hosted CI.

This is not a staging deployment, a real reviewer read service or production
registration. Before deployed use, review the dedicated permissions and the
read/audit lifecycle including a scoped pagination contract (the rehearsal
only shows the first 50), retention, map validation, and registration proof
delivery. Rollback is a source revert of verification files, with nothing to
reverse in a deployed database. No routes, grants, identity, recovery or
infrastructure were changed in the deployed application.

## 2026-12-05 — Super-admin-only role evidence

The same opt-in `rehearse.sh --dashboard` run now proves two additional
negative cases against a confirmed case, not an empty queue. A synthetic
active organization administrator can authenticate, complete TOTP and read
their own laboratory. A signed-in ordinary user independently completes TOTP.
Both receive HTTP 403 at the existing platform dashboard route, with neither
the test laboratory nor its application reference, and neither creates the
queue-read audit event. The authorized super-admin read remains successful;
the forced-audit-failure fixture now targets only that test operator.

Local PHP 8.4.28 / PostgreSQL 17.12: **1 test / 67 assertions** and four restart
checks passed. This is authorization evidence for the disposable rehearsal,
not evidence of an isolated hosted staging deployment, a new runtime
permission, or registration enablement. The separate design in
[draft #56](https://github.com/7spc/LI-system/pull/56) still requires review.

## 2026-12-05 — Bounded queue pages in the isolated rehearsal

The opt-in HTTP rehearsal now reads at most 50 cases per page (plus one
database row to determine whether there is a next page), ordered by
verification time and stable application ULID. The next-page token is
encrypted/authenticated, expires after five minutes, and is bound to the
current actor, browser session, environment and queue purpose. Every
valid page goes through the existing platform/MFA checks and commits a
redacted audit record. Denial, invalid or expired cursors and cursors from
another authorized reviewer's session do not write a queue-read audit.

Local PHP 8.4.28 / PostgreSQL 17.12: **1 PHPUnit test / 95 assertions** and
four restart-harness checks PASS with 51 cases across two pages. The
boundary splits a tied timestamp without duplicate or missing references.
Read isolation, audit-down refusal and normal laboratory access still
pass. Shell and PHP syntax checks and SQL-only restart mode also passed.
The test-only helper is neither a production route nor a grant. Runtime
binding, performance under load, key management, independent review and
an approved isolated hosted staging deployment remain unverified.

## 2026-12-05 — Local preflight for the approved Diyala chain

The owner approved the three identifiers only for the synthetic local
pilot; see [draft #56](https://github.com/7spc/LI-system/pull/56).
The optional dashboard rehearsal now checks the real PostgreSQL reference
tables with restricted runtime credentials and an exact, read-only
country → governorate → district → subdistrict join. It verifies the pinned
identifiers, application codes, and source references before querying or
auditing the queue. The renderer uses the matched catalog's labels instead
of hardcoded text. Only the disposable harness seeds or changes reference
rows; nothing imports the geography proposal or modifies staging or main.

The HTTP regression covers absent catalog, same subdistrict ID under a
wrong parent, and changed provenance. The latter two run while a verified
request exists. In every failure the queue payload stays unavailable and
no success audit is added. With the approved catalog restored, the original
role, page, restart and audit checks still apply. Entry point:
`bash tests/verification/stage4-persistence/rehearse.sh --dashboard`.
This is evidence for a test-only preflight, not approval or a deployed
authorization boundary. No application change, public registration, mail,
or independent permission approval is implied.

Local PHP 8.4.28 / PostgreSQL 17.12: **1 test / 104 assertions** and four
restart-harness checks passed. PHP syntax and quality contract checks passed.
