# Security Incident Response — Initial runbook
**Status:** Draft; contacts, legal obligations and exercises pending.

## Severity and activation
Potential PHI exposure, tenant boundary breach, compromised privileged identity, result tampering, ransomware, lost encryption keys and compromised analyzer ingestion require immediate triage. Establish incident commander, security lead, clinical safety lead, privacy/legal lead, operations lead and communications owner with current secure contact channels before launch.

## Response sequence
1. **Detect and preserve:** Record event time, scope, correlation IDs and initial evidence. Protect chain of custody; do not export unnecessary PHI.
2. **Contain:** Revoke sessions and credentials, isolate affected workers/devices, block abusive traffic and restrict access. Preserve critical clinical workflows via approved downtime procedure.
3. **Assess:** Identify tenants, patients, systems, data types, integrity impact, active exploitation and clinical safety consequences. Avoid unverified public claims.
4. **Eradicate and recover:** Fix root cause, rotate credentials/keys, restore from verified clean backups, reconcile clinical and event state, validate audit integrity.
5. **Notify and document:** Privacy/legal determines applicable reporting deadlines and recipients; clinical leadership coordinates safety communications. No invented statutory deadlines.
6. **Learn:** Postmortem, corrective tests, owner, deadlines and tabletop/drill improvements.

## Required exercises
Cross-tenant IDOR breach, compromised approving clinician, manipulated report, analyzer message forgery, stolen signing key, ransomware and failed restore. Record detection/containment/recovery times, evidence gaps and unresolved risks.
