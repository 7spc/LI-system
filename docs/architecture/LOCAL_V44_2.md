# V44.2 · Combined verification · 28 December 2026

Source baseline [V44.1](https://github.com/7spc/LI-system/commit/fa8adce373655043c4d043634e9caa46f76502f6). See [18-group register](AUDIT_V44.md) and [prior evidence](LOCAL_V44_1.md). The combined invocation covers scenarios in all 18 groups. Scope is synthetic data on disposable Linux clusters only.

## Repeat

Follow the dependency setup in LOCAL_V44_1.md. Use a trusted absolute executable path for LI_TEST_RENDERER (WeasyPrint 70.0 here) and LAB_CHROMIUM_PATH (Chromium 143). Run from the repository root.

```sh
bash local-dev/verify-all.sh
```

The script stops on the first failing suite. It runs Python, offline JS, domain checks, isolated intake and restore, then browser and renewal checks. The latter uses PHP CLI workers on native POSIX, a threaded gateway and independent browser contexts. Identity windows are spaced after a 429 during an earlier attempt. Server rate limits are unchanged. The test launcher passes the PDF override only during verification. Check for both server PDF markers since an installation without WeasyPrint may exercise the print fallback instead.

## Additional observations

* 04–05, 15. An unassigned employee received 403 for archive, QC and role changes. A revoked reviewer could no longer issue a report by POST. An approved payslip returned private PDF bytes and access was denied after reversal.
* 07, 09. Wrong scan was rejected, reprint retained the code and matching receipt allowed submission. Independent approval and report PDF export succeeded. PDF checks cover response type and signature, not typographic accuracy.
* 10–11. Two accounts submitted the same last slot in parallel. Only one saw a booking. The other received 404 on cancellation and 403 on an attempted report read for that pending visit. Cancellation released the slot for reuse. This does not demonstrate access control for another patient's already issued report.
* 17–18. The gateway no longer attempts a second response after a browser disconnect while writing a proxied body. Backup exercised PostgreSQL cold copy and restore with fresh storage and session invalidation.

## Remaining acceptance work

The complete release gate stays open. No Docker daemon or operator socket integration, signed Android device, GPS, push provider or external mail delivery was available. Android coverage uses the paired HTTP protocol. Repeat all two-lab HTTP role combinations, historical report and delivery cases, arrival PIN and changed-price scenarios, remaining stock and shift edge cases, and screen-by-screen translation, accessibility and print inspection. No clinical use or production approval.

The final invocation returned exit code 0. After rate-window delays stretched the workflow past the five-minute write grant in earlier attempts, the team suite now signs in with MFA in a separate browser context. No change to authentication lifetime.

## Redacted run evidence

Only static success labels are included. No account data, credentials or request logs.

~~~text
Ran 5 tests in 0.570s
OK
PASS 440 source selections, parent changes and coordinate preview
PASS validation, five plan summaries, back, early submit, Arabic/English and 422 retry
PASS SVG geometry, motion control, plan matrix, term handoff, mobile tabs and language with DOM doubles
PASS phone, split stock, atomic shortage, sample scope, quota and Baghdad midnight
PASS landing, two applications, validation and email confirmation
PASS session MFA and rejection with reason
PASS approval, plan integrity, invitation, logout. Checking restart next.
PASS two-lab QC and task visibility and QC write isolation
PASS 11 Android HTTP pairing, replay denial, device gate, signup, health revision and clear
PASS 17 health, runtime isolation guard, session and Android revocation, audit
PASS 17 cold PG17 copy, checksum and restore into new storage
PASS database restart, retained plan, inbox and encrypted support. INTAKE CHECK COMPLETE
PASS calendar month, leap year, Baghdad midnight and private renewal ledger
PASS private inbox denies missing token and wrong origin; gateway denies browsers without its cookie
PASS new Arabic web application, strict synthetic validation, one confirmation on duplicate submission
PASS dashboard Chromium: 320 to 1440, Arabic and English, theme, search, filters, mobile navigation, details, alerts, map and charts
PASS actual Laravel login, confirmation, dashboard navigation, tier approval and reviewer logout
PASS setup link from browser inbox, manager password and MFA enrollment, actual activation
PASS fresh manager login, password-only denial, MFA, automatic routing into the correct named active workspace and refresh
PASS manager GET ?work=1
PASS manager GET ?docs=1
PASS manager GET ?hr=1
PASS manager GET ?qc=1
PASS manager GET ?hub=1
PASS manager GET ?stock=now
PASS manager GET ?stock=insights-now
PASS QC device ledger
PASS stock ledger
PASS 06–09 desk to review and self-approval denial
PASS 10–11 two accounts, one slot, private booking and reuse after cancellation
PASS 10–11 patient signup, booking, cancellation and field boundary
PASS 14 private attachment round trip
PASS demo manager access, duplicate suppression, registry boundaries, stale catalog revision and mobile search
PASS phone-width inbox layout, no external services
PASS dashboard activation starts after setup only and remains isolated from manager login
PASS fresh manager MFA session for team and subscription checks
PASS manager dashboard 320–1440, Arabic/English, theme, keyboard, synthetic invitation and no-store
PASS 04–05 personal access without duty, finance and HR denied
PASS 15 server payslip PDF
PASS 15 payroll approval and reversal
PASS 15 contract visible to employee, member override denied
PASS 16 assigned task started, submitted and closed
PASS 09 server PDF
PASS 09 independent approval, repeat report, revocation and retained personal portal
PASS private staff inbox, registration, enrollment, acceptance, no manager controls and stale session denial
PASS seven-day notice, exact expiry denies both open sessions, invitation issuance and registration
PASS reviewer-only renewal, session MFA and live recovery of eligible members after lapse
PASS deputy read-only directory and summaries without emails or editing
PASS real scoped team report, suspension, least-privilege resume, revocation and cancelled invitation
PASS administrative audit keyboard, RTL 320 and LTR 375, print suppression, lab filters, deputy, renewal, paging, origin enforcement and rate limit
PASS area directory, Arabic and English search, keyboard, RTL 320, partial coverage and parent switching
PASS late monthly restart, early yearly carry, concurrent writers, replay, audit, preserved pause and suspended manager denial
PASS combined local run
~~~
