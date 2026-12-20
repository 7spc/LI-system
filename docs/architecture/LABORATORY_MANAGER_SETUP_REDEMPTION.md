# BR-005 / Stage 5: new-manager setup redemption

Baseline `5cd0d505da788c0d2bb7ea0c3ebd615cd5e2da35`. An approved new manager
can present the synthetic setup ticket at `/registration/manager-setup`.
This is a separate local/test-only feature and requires loopback, array mail,
a server-side DB session, a restricted runtime connection and a reviewable
database execute grant. Flag `LABORATORY_MANAGER_SETUP_PILOT_ENABLED` is off by
default; nothing adds the grant to normal environments.

- Opening the page is read-only. In the fixture the trusted caller places the
  case, the exact verified recipient challenge and the new setup proof in the
  URL fragment. Only the explicit same-origin, rate-limited CSRF POST submits
  them; the fragment is cleared and the proof is never sent to SQL un-hashed.
  The challenge ID is a binding, not another authentication factor. Only the
  private bearer proof authenticates this pilot step; no real delivery exists.
- The database checks the exact recipient, current approval with current
  matching evidence, separated login generation, and expiry with its own
  clock, after the canonical case lock. Only one receipt can consume that
  approval's ticket. Audit and receipt commit together. An old ticket cannot
  become current by retrying. The existing-manager path is intentionally not
  accepted by this guest endpoint.
- A success rotates the session ID and keeps a separate random continuation
  server-side. The receipt stores its digest and login generation. Neither a
  continuation nor a setup receipt is a login or authorization for any lab.
  Future password/MFA enrollment must independently require that continuation,
  guest status, current evidence, the same login generation and a bounded
  lifetime; the app must also clear it on login. No renderer or browser gets
  the continuation back. A lost session or uncertain response does not result
  in another ticket automatically.
- Failure reports expose no raw proofs, recipient addresses or credentials.
  Disable the flag and revoke the separately reviewed execute grant to stop
  the pilot. Retain append-only evidence; do not roll back by deleting rows.

Verification: `python3 tests/verification/laboratory-approval/rehearse.py
--foundation --upgrade` covers the Laravel endpoint and disposable PostgreSQL
with a narrow function owner, wrong recipient, stale approval, missing CSRF
or grant, contention on the case lock, audit-write rollback, a valid POST,
session rotation, replay denial and absence of account or lab activation.
Headless browser execution, the timed expiry boundary and hosted CI were
not part of this rehearsal. Before release, prove the actual browser
fragment/POST path and expiry; connect trusted delivery in Sandbox only;
design recovery/reissue; then finish new-manager password/MFA, eligible
existing-manager reauthentication and a transactional entitlement start.
