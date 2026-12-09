# Private Codespaces preview (no provider accounts)

Run only within remaining personal GitHub Codespaces included usage,
with a 2-core machine, short idle timeout, and no paid budget. Do not
continue if the free quota or the zero-spend condition cannot be confirmed.
No Neon database credentials, provider accounts, mail workers, live mail,
third-party deployment, clinical data or public registration.

Use the reviewed preview branch. The container starts its own PostgreSQL
on loopback, creates a separate restricted runtime role and applies
locked Laravel migrations to a new disposable database. It starts a
local web server for at most 30 minutes. Do not use the owner credentials
for the web process. No patient data are loaded. One synthetic super-admin identity is created
with a random test password and authenticator on each start. Its disposable
credentials live in a mode-0600 file outside the checkout and web root and
are removed with the database. Never print or post the fixture file.
Preview URLs and app data are temporary; not a staging/production host.

1. Set the GitHub Codespace to **2-core** and create only when remaining
   free usage and budget are confirmed. In VS Code **Ports**, verify that
   **8080** is **Private**. Never make it Public or forward PostgreSQL.
2. Open port 8080 while signed into the same GitHub account. Verify the
   real dashboard through password and authenticator MFA. Verify the
   private forwarded address denies a browser not signed into the owner
   account, including the sign-in page, assets and health check. Do not
   share the preview URL externally. Phone users can open the forwarded link in
   the same signed-in browser.
3. When done, stop the Codespace in the GitHub Codespaces dashboard.
   Closing the browser tab alone is not a stop. Delete the temporary
   Codespace after approval if no longer needed, as storage may count
   toward the included quota even while stopped.

The PR check is a Docker rehearsal of the launcher, migrations and platform
password/MFA/dashboard/logout on loopback. It also verifies that a guest
and a password-only session cannot open the dashboard. It does not create a Codespace or verify
its forwarded-port visibility, account entitlement or availability.
