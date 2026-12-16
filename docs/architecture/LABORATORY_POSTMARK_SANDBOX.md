# Optional Postmark verification for the laboratory pilot

The real registration and activation rehearsal uses a disposable database and
captures the synthetic registration link in memory. The optional
`--browser --postmark-sandbox` flags send **that same fixture link** once
through Postmark before Chromium follows it locally. This is not the
production delivery worker and does not enable Live mode, real recipients,
or public registration.

Use a securely managed environment for the authorized Sandbox server token
(`LI_POSTMARK_SANDBOX_SERVER_TOKEN`), its exact server ID
(`LI_POSTMARK_SANDBOX_SERVER_ID`), and a verified From address
(`LI_POSTMARK_SANDBOX_FROM`). Do not commit, paste into chat, put on the
command line, or log the token. Use only an authorized Sandbox server with
no operational webhook side effects. The previously revoked token is not
usable. Run `python3 tests/verification/laboratory-approval/rehearse.py
--browser --postmark-sandbox`. No provider calls happen without the
explicit flag and required values.

The provider integration is pinned to Postmark HTTPS with redirects disabled.
Before its only POST, verify the server ID, immutable Sandbox type and absence of outbound webhooks. The
recipient is always Postmark's blackhole address. Post-send reads must match
the Sandbox flag, message ID, recipient, synthetic link and reference.
Provider timeouts or uncertain sends do not trigger another POST. Treat a
later rerun as a new explicit test, not automatic recovery. This consumes at
most one Sandbox message per run.

Run `python3 -B tests/verification/laboratory-approval/test-postmark-sandbox.py`
to exercise the offline boundary, including refusal on Live/wrong ID, no
send for a foreign link, one fixed recipient, no retry, and provider proof.
Live provider evidence cannot be inferred from these tests.
