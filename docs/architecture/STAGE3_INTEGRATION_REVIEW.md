# E3c — integration source review (not independent verification)
Baseline cfd651de1588e380f1175e729021cd822c66fa8f. BR-001/002, BR-025–028, SEC-T04; S0-02 open.
## Findings and changes
- Shared login/recovery limiters cast arbitrary email input to string before validation. Use a bounded string-only normalized account key, retaining existing budgets and shared realm keys. Malformed inputs still reach normal validation.
- Worker checked token when claiming, but dispatch trusted an in-memory recipient/token and did not verify active lease again. Re-read encrypted durable row under lock and recheck eligibility/current token immediately before synthetic delivery; stale lease cannot dispatch or erase newer claim. Network is outside the transaction; a residual race after validation remains and must be addressed or explicitly accepted before SMTP. No external email.
- Platform MFA enrollment showed dashboard navigation before recovery-code acknowledgment. Keep link hidden until codes are acknowledged or a later MFA challenge succeeds. This is usability protection, not authorization; dashboard server checks unchanged.
## Release gates
- Stage 2 geography completeness/index benchmark remains unverified. Stage 3 code is a synthetic pilot, not deployment-ready. No clinical or registration work is activated. Independent security/code-owner review, actual PostgreSQL migration and concurrency, real browser and SMTP staging, least-privilege recovery grants, production mode fencing, approved full-factor-loss process and coordinated cutover/rollback remain mandatory.
- Added two regression cases for malformed input/shared realm throttling and stale claims/current-token recheck; existing tests retained. Browser recovery-code interaction still needs real browser verification. No runtime grants, dependency, schema or CI change. Rollback revert code only.
- NOT RUN: PHPUnit, lint, PHPStan, Node, Playwright, migration, security scans, concurrency and performance. No production activity or merge. Source review is not independent review and does not close S0 or Stage 3.

H1a addresses role/status session revival and platform role history through a new unapplied migration and current identity reload. See STAGE3_H1_IDENTITY_HARDENING.md; actual verification and independent review still required.

## Consolidated follow-up (H7)
Historical E3c observations are superseded where later source changes exist, not by executed evidence. See STAGE3_H7_READINESS_REGISTER.md for current source baseline, H1–H6 residual risks and H8 exit criteria. PR stays draft, merge/activation blocked.
