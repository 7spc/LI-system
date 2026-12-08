# Chromium browser rehearsal for the laboratory pilot

From the repo root, after installing the locked backend and browser dependencies:
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade --restore --browser`.
Use Chromium installed by the project's pinned Playwright version, or provide
a trusted local Chromium headless executable via `LAB_CHROMIUM_PATH`. The
test starts its own loopback DB and HTTP server; it cannot point at external
staging, production or a real user. Browser traffic is limited to the one
loopback origin. The PHP fixture requires a disposable database owner and
never serves as an HTTP endpoint.

- In a mobile-width context, load the captured synthetic confirmation link.
  Opening it alone leaves the application unconfirmed. Explicit confirmation
  advances it once; a request without the CSRF token is rejected.
- In a separate desktop-width context, prove a password-only platform session
  cannot review. Use three current, distinct authenticator steps to sign in,
  submit separate licence/authority attestations, and select and approve the
  plan. No subscription starts at approval.
- Use the real manager setup button and credential form. The test proves one
  setup receipt, pending enrollment without access, a fresh authenticator on
  explicit activation, one first subscription start, and no automatic login.
- Log into the same account, use fresh authentication and the second ticket
  to activate the fixture's separately approved second lab, and verify that
  both labs are accessible and the original receipt is unchanged. The second
  approval evidence is fixture-seeded under ordinary PostgreSQL constraints;
  it is not a second pass through the review UI.
- Secrets exist only in the disposable fixture and browser and are not
  published with artifacts. No live network email, recipient, payment,
  production setting, or live infrastructure participates.

This small mobile/desktop smoke test is not broad device or accessibility
certification. Before release still run the Postmark Sandbox provider path
with authorized access, verify the release environment and data scope, and
get independent approval. The old Sandbox smoke evidence does not certify
this integrated candidate at the provider.

The **Laboratory pilot verification** workflow reruns the same targeted
journey and populated upgrade/restore rehearsal on GitHub. The Application
foundation job supplies the separate full PHPUnit run. The pilot workflow
does not use provider credentials or the `--postmark-sandbox` flag, and
does not upload the disposable browser or database artifacts.

After both activations, the same browser sessions also exercise a separate
loopback process sharing the populated fixture database with all seven pilot
flags disabled. It checks that the pilot routes close, the ordinary platform
dashboard and both existing laboratory reads still work, and both activation
states are unchanged. This rehearses the configuration stop switch only;
it does not prove an infrastructure rollback, secret revocation or worker drain.
