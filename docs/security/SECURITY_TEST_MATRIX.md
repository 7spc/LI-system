# Security Verification Matrix — Planned tests
**Status:** All scenarios **NOT RUN**. This is a requirements-to-evidence plan, not a test report.

| ID | Threat/scenario | Expected security property | Milestone |
|---|---|---|---|
| SEC-T01 | Patient/report ID from another tenant | 403 or non-disclosing 404, no PHI | M1–M4 |
| SEC-T02 | Branch mismatch and revoked membership | Access denied immediately on sensitive operations | M1 |
| SEC-T03 | Mass-assignment of role, tenant, approver | Server rejects unauthorized fields | M1–M4 |
| SEC-T04 | MFA bypass, session fixation, stolen session | MFA enforced; session rotated/revoked | M1 |
| SEC-T05 | Concurrent approval with stale version | One authorized transition; other rejected and audited | M4 |
| SEC-T06 | Released result overwritten or deleted | Blocked; amendment version required | M4 |
| SEC-T07 | Cross-tenant FK mismatch | Database or authoritative transaction rejects linkage | M1–M3 |
| SEC-T08 | Duplicate order/replayed outbox event | Exactly one irreversible business effect | M3–M5 |
| SEC-T09 | QR/report token guessing or leakage | No public PHI; unauthorized retrieval denied | M4 |
| SEC-T10 | Analyzer spoofing, duplicate and malformed payload | Quarantined with provenance; no silent release | M5 |
| SEC-T11 | PHI/secret in logs, traces or queue payloads | Redaction and data-minimization tests pass | M0–M5 |
| SEC-T12 | Credential stuffing and rate-limit evasion | Layered abuse controls; alert and bounded responses | M1 |
| SEC-T13 | Unsafe upload/SSRF/injection | Validation and boundary controls reject malicious inputs | M1–M5 |
| SEC-T14 | Break-glass expiry and privilege escalation | Time-bound scoped access, audit and retrospective review | M1–M4 |
| SEC-T15 | Backup restore, key loss and ransomware | Verified restore and clinical reconciliation | M7 |
| SEC-T16 | Compromised CI dependency or leaked token | Provenance, secret detection and containment exercise | M0–M7 |

## Evidence format
Test ID, linked requirement, exact command, commit SHA, environment, synthetic fixtures, PASS/FAIL/NOT RUN, artifacts, reviewer, residual risk and rerun date. No test may be marked PASS without execution. Security review and penetration testing remain required before clinical release.
