# Stage 5 — end-to-end stored subscription preview

A browser rehearsal combining the [offline UI direction](https://github.com/7spc/LI-system/pull/58)
with the [durable synthetic store](https://github.com/7spc/LI-system/pull/59).
It is not an application route, real super-admin action, MFA verifier, billing
screen or deployed approval service. It is opt-in and contains one fictitious
case with two example plans. The isolated harness is never exposed externally.

The reviewer ticks the two simulated checks and selects a tier and term.
After saving, a reload reads the stored decision and shows no start date.
A second form simulates successful password setup and MFA, then performs the
durable activation operation. Starting the browser again after stopping both
HTTP and PostgreSQL preserves the decision and the exact start timestamp;
a conflicting re-approval cannot replace the stored tier, and retry cannot
start a second term or write a second audit event.

Run `bash tests/verification/stage5-activation/rehearse.sh --browser` with
PostgreSQL, Python 3, curl and the repository's locked Playwright available.
Set `CHROMIUM_PATH` only if using a separately installed test Chromium.
Without the flag, the original SQL-only harness still runs. Both servers are
bound to loopback with dedicated disposable data; the HTTP process uses a
restricted fixture role, no owner login. Requests use the exact local host,
same-origin POST and process-local form token. No personal/clinical data,
external mail, account, API/grant/migration or payments were added to the
actual application. No price or quota is assigned.

Verified locally with PostgreSQL 17.12 and Chromium 156.0.8078.114 at 375 px:
the five database checks plus the browser approval, reload, start gate,
server and database restart, replacement denial, single audit and retry.
Browser traffic remained on the loopback process. Revert verification files
to remove it; no live data needs rollback. Production Laravel binding,
reviewable real identity/setup authority and versioned plan policy remain
separate gates.
