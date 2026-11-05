# Threat Model — Initial draft

**Status:** Incomplete; security review required before implementing sensitive workflows.

## Assets and trust boundaries
Protected health information, credentials, clinical results, approval history, billing data, analyzer messages, private report files, tenant configuration, audit records. Boundaries: browser/mobile/desktop to API; API to database/queue/storage; lab devices to ingestion; organization to organization; operator to tenant.

## Primary threats and required mitigations
| Threat | Required control / validation |
|---|---|
| Cross-tenant IDOR | Mandatory server-side scoped authorization, adversarial integration tests |
| Mass assignment | Explicit allowlists and validated DTOs |
| Session theft / brute force | Secure cookies, rotation, MFA policy, rate limits and audit |
| Injection / unsafe files | Prepared queries, strict validation, safe upload parsing and isolation |
| Clinical result tampering | State machine, dual controls where appropriate, immutable version/audit trail |
| Analyzer message spoofing | Device identity, quarantine, integrity checks, replay defense |
| Notification leakage | Minimum necessary content and recipient verification |
| Event replay / duplication | Transactional outbox and idempotent consumers |
| Secrets disclosure | Secret manager, redacted logs, CI secret scans |
| Backup compromise | Encryption, restricted access, restore drills |

## Required follow-up
Assign owners, assess likelihood/impact, record residual risks, test negative cases, and obtain security/clinical approval before launch. No penetration test has been run.
