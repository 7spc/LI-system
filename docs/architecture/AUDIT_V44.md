# V44 · Requirements and acceptance register

Baseline 66349146fe534b61ad19ee5ba85ce082038ae6e9. Static review of selected sources, no build, runtime, migration, integration or acceptance execution. All acceptance rows are **NOT RUN**. Paths below are relative to backend unless noted. Pilot means a code path exists for local synthetic data. It says nothing about production readiness.

## Changes

* PatientPortal accepts operation-specific fields. Both clients show the existing 1–12 test limit per booking. It is independent of monthly appointment capacity. Android report responses omit internal file, reviewer, barcode, branding and order metadata. The issued snapshot stays intact.
* IssuesReports checks enabled sections for first issue. HandlesResults withholds new issue actions for disabled sections, keeps historical reports available to authorised readers and removes raw order lines before rendering. WorkspaceAccess loads the assignment list for managers only. Label-only views drop catalogue price collections.
* English training, support, employee, consent and search labels expanded. See [translation candidates](TRANSLATIONS_V44.md). Static candidates exclude exact dictionary matches. Review dynamic text, accessible labels, RTL and English rendering independently.
* No schema or volume change. Refresh open pages after updating. Android version 44 source only.

## Role and integration acceptance matrix

Use isolated PostgreSQL, two labs A and B with different managers and synthetic staff, two patient accounts and two devices. Record role, operation, expected and actual status, resulting rows and redacted audit evidence per case. Repeat denied reads and writes across labs, after revocation and after subscription expiry. A hidden link alone is insufficient. Require no unintended writes or disclosures. Restore a disposable snapshot between scenarios.

|ID|Requirement and source|Deferred expectation|
|---|---|---|
|01|Public entry, laboratory-start, laboratory-apply, plan-choices|Change published price and feature flags. Reload registration, check geography hierarchy, invalid combinations and stale plan submission. Doctor and pharmacy remain future modules.|
|02|Platform owner, routes/web.php, AuthController|Reject organisation credentials at platform login. Challenge MFA at login, verify ordinary authorised actions during a fresh session, expire and revoke sessions. Check platform audit scope.|
|03|LaboratoryIntakeController, LaboratoryConfirmationController, NewLaboratoryManagerSetupController|Local inbox confirmation, rejection, approval, activation, repeated tokens, renewal and expired term. Check that a second approval cannot create another account.|
|04|Manager and staff, LaboratoryTeamController, WorkspaceAccess, LisDemoController|Manager assigns one duty. Deny staff assignment and finance access. Revoke duty, disable results section and refresh shell, hub and direct POST. Check separate membership and term gates.|
|05|Personal employee, HumanResources, EmployeeSlip|Active eligible employee without a LIS duty sees only self, cannot override member, decide leave or read another payslip. Confirm approved slip disappears after reversal.|
|06|Desk, Registry, HandlesIntakes, ReceptionCommands|Register with consent, repeat Iraqi phone variants, distinguish different identities. Compare cash, discount, balance, duplicate payment and receipt. Desk cannot issue labels by default.|
|07|Labels, ReceptionView, ReceivedSamples|Allocate by assay, reject, recollect, receive, reprint and scan unrelated code. Verify no patient profile, payment or catalogue price data in label-only page.|
|08|Department technician, HandlesResults, AutoIssue|Only own enabled section. Require matching received sample. Save draft, submit, return and resubmit. Insufficient stock must leave review and stock unchanged.|
|09|Reviewer and manager, IssuesReports, lab-report|Deny self-approval and stale revisions. Disable section after approval and block first issue. Re-enable and issue once. Compare historical serial, PDF, header and rows after later style or section changes.|
|10|Patient, PatientBookings, BookingDirectory, HandlesBookings|Race last slot, duplicate time, cancellation, month rollover Baghdad, changed price, expired plan, walk-in and monthly boost. Confirm one arrival with matching PIN and original quoted prices.|
|11|PatientPortal, PatientAccess, PatientHealth, Android MainActivity and Link|Try 1, 12 and 13 selections, stale health revision, unknown keys, wrong device, second account and disabled delivery. Compare approved values and ranges on Android and web. Check GPS denial, logout during push and expired pairing.|
|12|Manager, HandlesOperations, ManagementInsights|Reconcile stock lots, expired batches, partial supplier payment, reversal and monthly expenses. Manual unlinked movements and salary expenses need reconciliation.|
|13|Quality duty, QualityDesk|Device revision, calibration date, flagged reading, follow-up and manager-only closure. Internal tracking does not constitute clinical release validation.|
|14|Archive duty, DocumentDesk|Restrict private documents, verify file size, type, digest, historic revisions and cross-lab downloads. Trusted synthetic files only. No malware scanner.|
|15|HR duty, HumanResources|Reject own contract change by staff, overlapping shifts, stale payroll and self-approval. Manager decision posts one expense. Reversal voids entitlement.|
|16|TaskHub, WorkspaceShell|Manager assigns, assignee submits, manager returns or closes. Deny unrelated members, stale task revisions and search after duty loss. Check language change and badge refresh.|
|17|Docker operator, local-dev/control43.py and snapshot.py at repo root|Stop writes, cold copy to new volume, corrupt disposable copy and reject, restore intact backup, compare records, invalidate sessions, unpair device and inspect service state. Keep original untouched.|
|18|All screens|Switch languages before and after navigation. Check currency, options, validation, print, keyboard access and reduced motion. Never translate free text or test values automatically.|

## Release blockers

Local runtime guards and synthetic fixtures remain intentional. Verify tenant policy behaviour with real transactions in isolation. Production identity proofing, domain mail, signed app distribution, live push provisioning, independent backup storage, clinical and privacy review remain outside this release. No real patient use. Resolve and repeat failed rows before any readiness decision.
