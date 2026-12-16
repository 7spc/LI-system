# BR-005 approved reviewer evidence and duplicate hold pilot

Base: merged #64, `6456c64e6ab9f5e70f09baeb39a66727b6d521f1`. Its application
approval required separate evidence but only the rehearsal inserted it. The
normal dashboard can now record a reviewer’s two manual attestations after
fresh TOTP and CSRF checks, for the exact confirmed request revision.
This is not automatic verification with an issuing authority.

- The issuer must already exist in the private reviewer-managed catalog and
  be enabled for review. The pilot does not install or verify real issuers.
- The licence number is entered as the issuer represents it, without case
  conversion or stripping significant zeroes or punctuation. The service
  binds an opaque HMAC to the issuer and number, never storing or displaying
  the number itself. There is no external authority query, document upload or
  identity disclosure in the response.
- The SQL function takes a transaction-held, issuer-and-number lock before
  matching. The first committed claim can proceed to review. A later matching
  case remains separate and is held. A number from a different issuer does
  not match. This feature neither revokes an earlier approval nor resolves a
  hold; handle exceptional reissuance/branch cases through a separate reviewed
  path rather than clearing the hold automatically.
- Each successful action appends one evidence revision, one claim, and one
  audit event together. It cannot approve the request, activate a lab, change
  an entitlement or send mail. Absent/changed/withdrawn/already approved
  evidence is not editable by this path. No ordinary app role receives
  permanent grant to read the new tables or call the writer.

## Rollout gates
Disabled by default; guarded by the already hard-disabled-outside-local/testing
approval pilot. The disposable rehearsal temporarily grants only the one
function. Before a production grant consider independent attestation authority,
backfill/reconciliation during migration (including already reviewed cases),
issuer-specific canonicalization, source provenance and evidence retention.
Use a stable 32-byte matching key in a secret manager; the keyed tag pinned per
issuer rejects a mismatched application setting. Do not rotate it
unilaterally: first design and rehearse a key-version transition that preserves
matches. Review cross-project observability so form bodies never reach logs.
The real issuer directory, secret provisioning and approval remain open.
To roll back, disable and revoke writer access; retain the forward-only data.

## Verification
Run `python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade`
on disposable PostgreSQL. The combined regression uses the actual HTTP writer,
then an independent database connection to test lock wait and committed hold.
Separate manager setup, real subscription storage, staging and final deployment
verification remain outstanding; this is not a release authorization.
