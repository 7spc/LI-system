# Local LI-System lab

Use synthetic names, disposable passwords and addresses ending in @example.test only. No clinical data or provider calls. The temporary database is discarded on stop.

On Windows, start Docker Desktop with Linux containers. Extract to a new directory, run START.cmd, wait for LOCAL READY and open OPEN-INBOX.cmd. Keep the private inbox tab open. Use the same browser throughout. STOP.cmd ends the session. The first build downloads dependencies.

For native Linux install PHP 8.4 with the Laravel extensions, Composer, PostgreSQL 17 tools on PATH and Python 3. From the project directory run the following.

    composer install --working-dir=backend --no-dev
    python3 local-dev/run.py serve

In a second terminal run the following and open the returned private inbox link on the same computer.

    python3 local-dev/run.py inbox

Open the form, submit a fictional application, refresh the inbox, confirm the message, then review it from the platform dashboard. Use a fresh code for each operation. Sign the platform operator out after approval. Choose the matching message in the inbox, retrieve setup and enroll a separate authenticator. Save the recovery codes privately. Sign in with the manager email, the new password and a fresh code to enter the laboratory. The issuer reference and platform login belong to the reviewer only.

The application gateway on port 8090 requires the per-run HttpOnly cookie set by opening the protected inbox on port 8091. Keep both published only on 127.0.0.1. Do not publish or share the links or log the inbox output. The local test runner uses disposable fixtures only. From the project root, after installing test dependencies and Chromium, run the following.

    python3 -B local-dev/run.py serve --verify

### Manage the team in the local lab

Use the manager's Invite employee button with a second fictional @example.test address. Note the invitation suffix and sign the manager out under My account. Refresh employee invitations in the private inbox to capture one additional message at a time. Open the matching invitation, register or sign in as the recipient, complete MFA, save the recovery codes and accept membership. Refresh the manager dashboard after signing back in. Grant the employee either aggregate report, pause access or resume at the basic level. Changes require a new employee sign-in. Never use the same account for the manager and staff member in this laboratory. See [the access contract](../docs/architecture/LABORATORY_TEAM.md) for scope and boundaries.

## Shared subscription and deputy access

After activation, sign out and use the platform account in the private inbox. Under Subscriptions, open the matching laboratory, check the application reference and end date, choose Renew subscription, select a term, confirm the target and enter an unused six-digit code. A Baghdad calendar month or year extends a live term or starts at renewal after expiry. Refresh before retrying an uncertain result. This does not collect money or unsuspend employees.

A manager can select Deputy manager under an active employee's Permissions. On next sign-in the deputy sees membership references, dates, statuses and both summaries. The separate summary grants survive removal of the deputy role unless explicitly cleared. Pause removes all optional grants. See [the contract](../docs/architecture/LABORATORY_RENEWALS.md). The disposable verification runner exercises time boundaries automatically. No time control is exposed by the application.
