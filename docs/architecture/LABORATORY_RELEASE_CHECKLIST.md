# Laboratory pilot release checklist

A merge to main is not a deployment. Default-off flags, lack of production
grants and Sandbox-only mail stay in place until each affected gate is signed
off on the same candidate. Never use real applicant or patient data in tests.

| Gate | Current boundary | Exit evidence before rollout |
| --- | --- | --- |
| Intake and confirmation | #64 merged; in-process synthetic mail and separately gated Laravel confirmation | Authorized pilot geography and identity inputs; restricted issuer/worker roles; Postmark Sandbox only on exact candidate; verify one-use link and ambiguous provider outcomes; no real delivery |
| Human verification and matching | Additive attestation/match candidate; manual reviewer input, no verified production issuer registry | Source of truth for approved issuers and their exact licence-number formats; insert-only audit, hold reconciliation with authorized operators, stable key provisioning/rotation rehearsal and backfill before enablement |
| New and existing manager setup | Default-off candidate exercises both activation paths in local Chromium; Sandbox delivery and reviewed grants are open | Setup proof tied to the exact approval and identity; account setup plus MFA for new manager; existing manager preserves first lab and cannot use an unrelated proof |
| Effective entitlement | No production subscription start; synthetic receipt now tied to activated membership | One audited transaction for role, entitlement and effective date only after successful manager activation; prove concurrent/retried activation, stale evidence and rollback. No billing without separately approved policies |
| App and data verification | Local Chromium and logical fixture restore are distinct from GitHub project checks | All project and targeted checks, Chromium, restrictive grants, synthetic populated upgrade/restore, isolation and capacity evidence, approved rollback and worker drain |
| Release environment | No approved staging/production destination or release window | Choose a verified staging host first; use trusted database TLS, separate credentials, backups, observability with no private payloads, and tested rollback. Review candidate, then obtain explicit authorization for the actual target and rollout |
| Nationwide registration | Synthetic/pilot geography is not national coverage | Authoritative current governorate/district/subdistrict hierarchy and codes; no silent fallback to incomplete lists |

For an initial bounded pilot, preserve the approved locality only; do not
treat it as nationwide authorization. Do not reopen the separately deferred
full-factor-loss Super Admin recovery work. Track any production risk from
that decision explicitly rather than assuming recovery was verified.

## Stop switch and sequencing
When the time comes to approve deployment, confirm the precise revision,
environment, authority and data scope first. Record a pre-change backup
and successful recovery drill and disable new submissions before draining
workers on rollback. Preserve audit and evidence rows; disable routes and
revoke scoped capability grants rather than destroying append-only data.
Keep public registration and provider Live delivery off until separately
authorized. No runbook item here grants permission to change a live system.
