# Secure Software Development Lifecycle
**Status:** Policy proposal; required CI checks are not yet implemented.

## Standards and approach
Use OWASP ASVS as a verification checklist, OWASP API Security Top 10 for threat coverage, and NIST SSDF principles for development governance. Standards alignment does not establish compliance.

## Every change
- Trace requirement IDs, clinical/tenant boundary, risk, data classification and test cases.
- Review dependency/lockfile changes, license implications and provenance; never commit secrets or patient data.
- Apply safe validation, output encoding, parameterized queries, mass-assignment allowlists, least privilege, timeouts, bounded retries and secure file handling.
- Require tests for cross-tenant IDOR, role bypass, stale writes and relevant misuse cases.
- Update `PROJECT_MAP.md` with actual evidence, not unverified completion claims.

## CI target (must be implemented during M0)
PHP formatter/static analysis/unit/integration tests; TS typecheck/lint/build/browser checks; migrations and tenant FK tests; dependency and secret scanning; OpenAPI contract checks; security regression tests; map integrity. Configure branch protection, restricted secrets, least-privilege workflow permissions, pinned actions and code-owner review. Do not treat the current map-only workflow as a full security pipeline.

## Review and release
High-risk auth, tenancy, clinical result, audit, crypto and migration changes require designated reviewers. Release requires independent security testing, vulnerability triage, rollback plan, backup restoration, clinical/legal sign-off where applicable and documented exceptions. No automated scanner guarantees detection of all vulnerabilities.
