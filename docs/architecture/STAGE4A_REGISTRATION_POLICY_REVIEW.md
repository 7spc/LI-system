# Stage 4A.2 — Registration policy decision packet
Date: 2026-11-27. Source baseline 0693c6f4aba1ad66a487c53b72125002c9b5c75f; draft PR #53. BR-005 and interfaces to BR-001/002, BR-003/004, BR-006–012, BR-013–016, BR-018–028. Companion to STAGE4_REGISTRATION_DESIGN.md and ADR 0004.

Status: the review-screen and manual verification scope below is owner-approved. The remaining proposals require their own decisions.

## Owner decision — 2026-12-01: laboratory application review

The owner confirmed the proposed review screen and workflow in the project conversation on 2026-12-01. This is product approval for the following scope.

| Decision point | Approved behavior |
|---|---|
| Initial application | Collect contact name, email, laboratory name and validated governorate, district and subdistrict. Confirm email. Collect no identity or licence scans at initial registration. |
| Review screen | Show application reference, submission date and state, laboratory and location, applicant name, verified email and capacity (owner or authorized manager). |
| Manual review | Record the laboratory licence reference and issuing authority. Record how the reviewer verified the applicant's authority, including the delegation reference for a manager. Track email confirmation, laboratory verification and authority verification separately. All three must be confirmed for approval. |
| Decision | On approval the Super Admin selects a tier and monthly or yearly term. On rejection record the reason. Record the deciding operator and time. |
| After approval | Show approved awaiting account setup. Password setup and MFA precede operational access. |

The Super Admin selects the tier and monthly or yearly term at approval. The term starts once, when activation succeeds after password setup and MFA and the laboratory administrator gains operational access. Pending setup or failed activation consumes no subscription time. Retrying the same activation preserves its original effective timestamp.

Retention period, appeal rules, duplicate-facility matching and technical implementation parameters remain open. Stage 3 security and independent verification gates still apply.

## 1. Existing product direction (not new decisions)
One independent system has one main admin; main admin registers and verifies email, then waits for Super Admin approval. Each independent system has one effective subscription with monthly/yearly term selected by platform admin. Local users share that subscription. Public registration must never create a Super Admin. Patient app is separate. Initial operational workflow is laboratory only; pharmacy/doctor deferred. No automatic billing, inferred geographic entries or clinical authority from email verification.

## 2. Proposed decisions for owner review
| ID | Recommended policy | Alternatives / unresolved issue | State |
|---|---|---|---|
| R4-01 | Initial public intake remains laboratory-only. Reuse the authenticated ordinary identity for additional laboratories; review each laboratory separately. | Public email submissions cannot attach an existing identity. Duplicate-facility and concurrent pending application limits require design. | Existing-manager direction recorded; detailed rules proposed |
| R4-02 | Verify email first; store only a private applicant record. Defer reusable password and normal IAM identity creation until after approval, using a fresh single-use setup proof. | Earlier credential setup requires a dedicated pending-identity state and separate authentication policy; current active-only realm cannot be reused. | PROPOSED |
| R4-03 | Minimal intake: contact name, confirmed email, laboratory display name, validated governorate/district/subdistrict. No patient data, national ID, license scans or attachments in initial intake. | Which professional/facility evidence is required to approve a real lab remains a separate legal/product/privacy decision; email alone insufficient. | PROPOSED |
| R4-04 | Separate short-lived applicant context, bound to one application and proof version; status reads only for that case; fresh email proof to resume an expired context. No normal user session or membership. | Stronger status authentication may be needed depending on data shown and mail risk. Do not use public case-ID/email search. | PROPOSED |
| R4-05 | Pending-review submissions immutable for review; changes require a reviewed replacement/revision process. Permit authenticated withdrawal before decision; no automatic reactivation on rejection. | Appeal/reapply cooldown, retention, reviewer reason visibility and legal obligations remain undecided. | PROPOSED |
| R4-06 | Stage 5 approval records decision, one reserved ownership relationship and selected versioned subscription terms atomically; no operational tenant access until controlled password/MFA setup and effective entitlement checks pass. | Exact identity/tenant materialization requires Stage 5 design. Term start at successful activation is owner-approved. Never call current invitation accept to activate unapproved or unsubscribed applicant. | PROPOSED |
| R4-07 | Fail closed on unavailable/inconsistent authoritative geography; no free-text substitute or guessed IDs. | Approved reconciliation route may be needed for incomplete lower-level catalog; PR #52 independent and incomplete. | PROPOSED |
| R4-08 | Default-off, separate narrow registration interface and delivery workload, no owner credentials, no broad writes to users/organizations/audit. | Exact workload role and transaction API need security review and measurable capacity. | PROPOSED |

## Additional laboratory from an existing manager account

The owner's direction is to continue with one ordinary manager identity and a separately reviewed application for each additional laboratory. Implementation remains gated by the Stage 3 review. The following acceptance cases describe the design for implementation.

| Event | Expected result |
|---|---|
| Signed-in manager starts an application | Bind the applicant to the authenticated ordinary account on the server. Collect the new laboratory's details and location. Keep the existing password and MFA enrollment. |
| Applicant submits | Create a separate application and revision for the new laboratory. Record submission once on retry. Pending review grants no access to the new laboratory. |
| Super Admin reviews | Show the proposed laboratory and applicant capacity; verify the new facility licence and the applicant's authority for this facility. Existing laboratory approval supplies no proof for the new one. |
| Super Admin approves | Select the new laboratory's tier and term. Recheck applicant eligibility and approval revision. Reuse the existing identity. Only successful activation starts this laboratory's subscription clock. |
| Application is rejected, withdrawn or retried | Keep the first laboratory's membership, subscription dates, limits and permissions intact. Repeated approvals cannot create duplicate ownership or entitlements. |
| Manager changes laboratory after activation | Authorize each request against the selected laboratory and its effective subscription. A shared identity alone does not authorize access. |

Public intake continues to give a generic response for an existing email. The signed-in flow must not accept an email or actor ID as proof of ownership. Exact facility deduplication rules and the number of simultaneous pending applications remain policy/design questions; do not enforce a blanket one-laboratory-per-email rule.

## 3. Candidate synthetic verification parameters (not production defaults)
| Parameter | Proposed starting point for test design |
|---|---|
| Email proof | 30 minutes maximum lifetime, random opaque 256-bit token, one successful redemption |
| Resend | 60-second cooldown; rotation invalidates prior proof |
| Applicant context | 15 minutes idle, 60 minutes absolute; only own application |
| Abuse controls | Start from existing recovery account/IP budgets (2/account/min and 5/IP/min) for review; registration-specific shared budget and global limits to be decided after NAT/accessibility and load measurements |
| Delivery | Bounded attempts, lease and age checks, same valid proof retry, no mail under database locks |

These numbers are proposed synthetic acceptance inputs. They are not set in config or approved production policy. Application expiry, retention, retry strategy, queue quotas and real mail/SLO policy remain open. Never retain raw tokens or proof secrets in audit. Use reviewed trusted HTTPS origin; GET/link scanners do not consume proofs.

## 4. State separation and Stage 5 handoff
Keep four independent dimensions; names below are logical, not final database enum values:
- Applicant review: awaiting_email -> email_verified -> pending_review -> approved/rejected; withdrawn/expired where permitted. Terminal decisions cannot silently become pending or approved again.
- Proof/context: issued -> consumed, expired or superseded; generation checks prevent resurrection.
- IAM: no normal identity for initial pending applicant under R4-02; after approved setup, ordinary identity only, with confirmed MFA before any operational route. No reuse of active-only login/enrollment as an authorization shortcut; restricted setup context needs a separate reviewed contract.
- Entitlement: no operational entitlement before approved Stage 5 action; exactly one effective subscription per system; assignment and effective start/end distinct. No membership/permission from review state alone.

Approval input must include stable application ID and revision, intended versioned plan/term and idempotency key bound to authorized operator. Candidate approval transaction rechecks current platform authority, fresh MFA, application proof/revision and eligibility, geography, duplicate owner/system, audit and outbox. Failure leaves no partial active organization or entitlement. No payment API implied. Later setup must recheck current approval, eligibility, subscription and identity state; fresh password/MFA setup does not resurrect independently suspended identity. Stage 5 must apply the approved effective-start rule above.

Super Admin dashboard contract: pending-review queue uses bounded cursor on state/created_at/ID, administrative metadata only; status/count projections distinguish pending review, approved awaiting setup, active, rejected and suspended/expired. Sensitive email/contact metadata only through authorized read service with audit as required. No PHI, clinical claims, raw proof, hash, password or recovery codes. Dashboard shell stays disconnected until stages 4–7.

## 5. Acceptance matrix for implementation handoff
| Case | Expected invariant |
|---|---|
| Anonymous submits platform role, user ID, approval or plan | Reject forbidden fields; no mutation or privileged registration |
| Same email is active ordinary, suspended, or has any platform history | Generic intake response; no overwrite or activation; existing managers use the separate authenticated flow |
| Duplicate/parallel requests and resend/redeem race | At most one valid proof per live application generation; old proof denied; no account enumeration or notification flood |
| Wrong case, old context, stolen application ID, expired/used proof | Deny without leaking data or creating session/membership |
| GET from scanner or fragment copied into logs | No verification state change, no secrets in server URL or telemetry |
| Unverified submits metadata or opens tenant/native/platform route | Deny; no tenant or admin creation |
| Incorrect geo hierarchy or missing lower-level entry | Deny completion; no invented location |
| Audit or outbox failure during committed transition | Entire transaction rolls back |
| Withdrawal races review, concurrent approval, stale revision, replayed key | One consistent outcome with authorized idempotency; no duplicate owner/subscription |
| Approved but setup incomplete, no MFA, future/expired subscription, suspended identity | No operational access; existing result safety not governed by commercial quota |
| Legacy invitation paths | Preserve current valid behavior pending separately reviewed migration; no path into new approval gate by alternate route |
| Load, mail failure, stale worker and expiry | Bounded queue, retry and cleanup; generic/timing response measurements; no network under account/tenant locks |

Tests above are acceptance specifications only. No executable regression authored in this documentation increment. Actual coverage is required with each implementation increment and all existing tests retained.

## 6. Approval checkpoint
Proposed decisions R4-01–08 require explicit owner policy acceptance plus applicable security/privacy/operational review. Professional verification evidence, legal retention, production thresholds, and facility deduplication rules remain open even if the initial design direction is accepted. H5c approval and upstream verification are separate gates. No implied production permission. Next safe step: record owner decision on the initial lab-only, one-live-application, email-first, deferred-password and restricted status flow; review remaining policies, then design schema/interfaces on approved base after applicable gates. Source rollback: revert this documentation increment as a unit before implementation, preserve historical decision record.

All tests NOT RUN; independent review NOT VERIFIED. No runtime, CI, migration, grant, mail or data mutation. No merge or deployment.

## Duplicate-facility policy and remaining proposals for the review queue

Owner confirmed on 2026-12-05: keep separate stable ULIDs for separate applications.
When a verified licence reference and issuing authority both match an earlier
application, put the second approval on hold for manual reconciliation, neither
automatically approving nor rejecting it. Leave the first application unchanged.
This decision does not authorize ownership transfer, a second entitlement, a
production uniqueness migration, or automatic resolution of a held case.

Submission retries for one application reuse its application reference. The
other cases below remain proposed; licence registry identity, significance of
characters and zeros, branch exceptions, retention and appeal policy still
require review.

| Case | Proposed reviewer behavior |
|---|---|
| Same manager, genuinely different laboratory | Review the new licence and applicant authority independently. Keep the first organization, permissions and subscription unchanged. |
| Similar name or address | Show a possible match to the authorized reviewer. The applicant receives the ordinary status for their own application. Similarity alone does not decide eligibility. |
| Same verified issuing authority and licence reference | Put the approval on hold for manual reconciliation. Preserve both application histories. Check whether the authority permits a shared reference for branches or has reissued the number before treating the records as the same facility. |
| Reviewer confirms it is the same laboratory | Record the reason against the application under review. A new submission cannot transfer ownership, create a second entitlement or disclose the existing manager. Ownership disputes require a separately authorized process. |
| Two reviewers or tabs approve matching applications concurrently | Recheck the verified facility identity and latest review revision within the approval transaction. If another decision already committed, return a conflict for review without creating a second organization. |

The licence is verified during review; public intake continues to collect the approved minimal fields. Keep issuer-specific identifiers as supplied, including significant zeros. Confirm matching rules and exceptions before adopting a database uniqueness constraint.

## Rejected-application retention decision (limited pilot only)

Owner confirmed on 2026-12-05: retain contact/identifying details for 90 days
from rejection. If an objection is still open, do not redact the case.
After the objection closes, an already-due case may be redacted on the next
run; closing does not restart the 90 days. Keep only minimal non-contact
decision metadata after redaction. Free-text reasons and evidence can contain
personal details and are not copied into the retained audit summary.

This is an operational preference for the limited test scope, not a legal
retention conclusion or authorization to delete real artifacts. Opening and
closing objections, concurrency with redaction, backups/exports, notification
timelines, detailed appeals policy and production data rules still need
separate review. Never apply this to clinical records, approved or pending
applications.
