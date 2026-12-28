# V44.1 · Local execution record · 28 December 2026

Base f9de1995d47a59a4fe7cc500f0b4f44ee69a633d. The [original acceptance register](AUDIT_V44.md) remains the scope. Evidence below describes executed subsets. No production access or real data. Disposable PostgreSQL 17.12, PHP 8.4.27, Composer lock without dev dependencies, Node 24, Playwright 1.58.2, headless Chromium 143, Python 3.12. Native Linux launcher. No Docker engine, Android runtime or external delivery. No Unix socket permission in the runner, so the operator command implementation was exercised directly.

## Corrections

* Local gateway now forwards the numeric subscription expiry and boolean seven-day notice required by the team UI. Other internal X-LI headers remain filtered.

* SQLSTATE 23514 on changing a plan. New forward migration normalises the ledger actor after checking the actual login identity. Existing plan records and grants remain intact. Use START.cmd to apply after a cold backup.
* A string salary caused a strict PHP number_format failure when reading an employee profile. Salary, bonus, deductions and supplier down payments are now normalised after validation. Historical string amounts are converted on read.
* Empty health profiles remain JSON objects after clearing. Tested through the paired HTTP client.
* Opening a QC follow-up now uses the check ID as its revision instead of carrying over the calibration revision. Exercised stale and current readings, corrective action and closure.
* Updated offline DOM doubles for bilingual controls, catalogue and workspace selectors, and scheduled test traffic across normal rate windows. No production limit changes.

## Executed evidence

|Group|Observed local checks|
|---|---|
|01|Landing, dynamic prices and coupon after discount, stale plan, five tier summaries, 440 geography selections.|
|02|Platform MFA boundary, wrong realm denial and logout.|
|03|Synthetic applications, duplicate, confirmation, rejection, approval, invitation, enrolment and activation. Focused rerun passed both warning headers, exact expiry for manager and staff, renewal, concurrent writers, replay and audit.|
|04|Foreign workspace URL denied. Runtime role in a rolled-back two-lab fixture read only its own QC and task events. Cross-lab QC inserts denied in both directions. Reviewer access granted then revoked.|
|05|Personal portal available without a LIS duty and after revocation. HR, finance and main workbench denied to unassigned employee. Submitted member override rejected.|
|06|Phone formats, consent, visit creation, discount, cash and outstanding payment.|
|07|CBC label and matching scan, assay scope.|
|08|Draft and submit from manager account.|
|09|Self-approval denied, second employee approved, repeat report stable, English fallback printed to A4 PDF bytes with Chromium. Direct server renderer absent.|
|10|Publish, reserve, invalid cancellation fields, cancel, quota and Baghdad midnight.|
|11|Browser account and paired Android HTTP contract, invalid device, replay denied, stale health write and clear.|
|12|Manager finance and insights reads, stock creation, partially paid purchase and pure allocation checks for expiry, splitting and shortage.|
|13|Device, calibration, stale reading rejected, flagged check, action and closure.|
|14|Private PNG uploaded and downloaded with byte equality.|
|15|Contract visible to employee, net pay verified after approval, linked expense reversal visible on employee portal.|
|16|Manager assigned a task. Staff saw, started and submitted it. Manager closed it.|
|17|Real cold database copy and restore to new storage, retained plan, encrypted support and inbox, no restored sessions. Corruption rejection with synthetic file tree. Health, role guard, device and session revocation and audit.|
|18|Platform and manager responsive checks at 320–1440, language and theme switches.|


## Reproduction

Use an isolated Linux workstation with PHP 8.4, PostgreSQL 17 tools on PATH, Composer, Python 3.11+, Node and Chromium. Install the locked dependencies with composer install --no-dev in backend and npm ci in backend/tests/browser. Set LAB_CHROMIUM_PATH to the Chromium executable. From the repository root run each command independently. Do not use an existing pilot database. The native launchers create temporary clusters and bind to loopback.

```sh
python3 -B -m unittest discover -s local-dev
node local-dev/directory-unit.cjs
node local-dev/portal-unit.cjs
node local-dev/landing-unit.cjs
php local-dev/domain44.php
python3 -B local-dev/run.py serve --check-intake
python3 -B local-dev/run.py serve --verify
```

Five unit cases, three offline JavaScript checks and the PHP domain checks passed. Syntax scans covered 188 PHP files under app, config, database and routes plus 36 identity scripts. The browser run includes deliberate pauses for rate limits. Do not publish raw browser logs or fixture state.

## Still open

The last combined run lost its temporary environment before a final status was collected. Earlier workflow checks and the separate successful renewal rerun provide split evidence only. Repeat --verify from a fresh cluster.

The original matrix includes more cases than this run. In particular, check the full two-lab role matrix over HTTP, concurrent last-slot booking, revoked delivery and report linkage across patient accounts, live GPS and push on a device, signed Android installation, external delivery, Docker socket transport, native PDF rendering, accessibility and visual translation review before release. Never use this pilot for clinical decisions.
