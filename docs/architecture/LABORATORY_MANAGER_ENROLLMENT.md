# BR-005 / Stage 5: new-manager credential verification pilot

Parent `192dbd7e053c3c0d9c5a118dcbd977acdaac8291`. The Laravel setup
page opens a separate Arabic password/TOTP form. Both routes remain off by
default and hard-block non-loopback and non-local/testing configurations.
No default database grants, new user, MFA enrollment on a live account,
organization, staff role, subscription, or external email is created.

- The verified ticket opens an encrypted server-side continuation bound to
  the newly rotated guest session. Cloning its contents to a different session
  does not grant access. Normal authentication discards the previous session.
  The authenticator key is shown only on the authorized no-store form for
  manual local setup; it is not sent to an external QR service.
- The password follows existing strength rules with a 128-character cap and
  is Argon2id hashed; the MFA secret is encrypted and the accepted TOTP step
  retained for anti-replay when activation eventually occurs. Nothing sends
  password, TOTP, MFA seed or continuation in a URL, audit or SQL plaintext.
- PostgreSQL checks the same login epoch and the latest approved matched
  evidence under the case lock. The original 15-minute ticket window is not
  extended. The POST requires CSRF and has independent session/IP limits.
  Audit and draft are atomic; an already-staged draft cannot be overwritten.
- This is synthetic until a reviewed lifecycle purges expired and consumed
  credential drafts and test delivery proves exact recipient binding. A
  separately authorized transactional activation must check the current
  approval and session again, preserve the verified TOTP step, prevent
  colliding accounts, grant only the intended lab role, and start the
  approved subscription once. The existing-manager path still needs its
  own fresh-MFA path and must not change the first laboratory. The pilot
  does not establish a verified real laboratory name or applicant identity.

Verification: run `python3 tests/verification/laboratory-approval/rehearse.py
--foundation --upgrade`. The Laravel HTTP rehearsal uses restricted PostgreSQL
roles and synthetic data. It checks a valid TOTP and password, wrong code,
missing CSRF, no grant, session binding, epoch round trip, audit-failure
rollback, replay rejection, encrypted storage, and no account or lab. It
does not replace a Chromium/browser journey, provider Sandbox, timed expiry
and recovery drill, independent review or approved deployment.
