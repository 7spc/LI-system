# Stage 3 web login generation and operational transition

The browser session now has a server-issued web-login epoch. It is checked against the
authoritative singleton `web_login_mode_state` on the primary PostgreSQL connection for
each guarded request, including password-only sessions waiting for MFA. The epoch is
independent of the account security version and of the scoped-recovery pilot epoch.
Legacy and separated mode both require the exact epoch. Sign-in snapshots it before
credential verification, so a transition begun during a request cannot silently upgrade
its newly minted session. A mode mismatch returns unavailable rather than accepting
credentials or an authenticated request on a stale application node.

The additive migration seeds **legacy**, epoch 1. The existing flag remains off by
default; it must match the row. Unstamped sessions from before this change need fresh
password and MFA once. The application database role may read the row, not change it.
The schema owner can transition only to the other mode, incrementing the epoch exactly
once in the same transaction. Repeating the same mode, changing only the epoch, deleting
the row, and truncating the table are rejected. This is not an application privilege or a
new recovery-factor mechanism. Native API credentials are unaffected.

## Isolated rehearsal and separate approval gates

This note does not authorize changes to production or enable the public account flow.

1. Apply the migration and the restricted runtime grants in an isolated environment.
   Leave the deployment flag off for the legacy path and validate that all nodes read
   the same primary state. Practice a fresh sign-in and check the protected session.
2. Before changing mode, stop incoming browser authentication and protected requests
   and drain in-flight requests on **all** nodes. No middleware can undo a request
   already admitted before the fence. Ensure no old binary or old database connection
   profile can serve authentication during or after the transition.
3. Only through a reviewed owner operation, transactionally select the singleton and
   transition to the other mode using the expected previous mode and epoch; require
   exactly one updated row. Update the fleet flag and reload config/processes while
   traffic remains stopped. Confirm the mode and generation agree everywhere. The
   database trigger checks the exact increment; never disable the trigger or overwrite
   the row to force agreement.
4. Verify old sessions need fresh sign-in, fresh sessions enforce existing MFA and realm
   rules, and a deliberately stale synthetic node fails closed. Rehearse both transition
   directions. If the check fails, keep traffic stopped; do not restore an earlier epoch.

A rollback of **mode** uses another increment and current binaries. Do not restart
pre-generation binaries or restore data from an earlier snapshot against reusable
browser sessions. If restoring the database is necessary, isolate the restored
environment and invalidate all browser sessions in every relevant store before any
traffic; verify no old binary or session store can serve requests. Preserve the
monotonic state where possible. Independent review, populated restore/rollback
evidence, recovery rollout, and production authorization remain separate.
