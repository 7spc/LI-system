# LI-system — Healthcare Integrated System

Planning-stage, multi-tenant laboratory information system with a roadmap for broader healthcare services. **No application code or deployed product exists yet.**

## Start here
1. [Living project map](PROJECT_MAP.md) — current paths, progress, evidence and agent handoffs.
2. [Engineering constitution](AGENTS.md) and [feature checklist](FEATURE_CHECKLIST.md).
3. [Master specification](docs/specifications/Healthcare_Platform_Master_Specification_V1.md).
4. [Implementation plan](docs/planning/Healthcare_Platform_Implementation_Plan.md) and [roadmap](docs/planning/ROADMAP.md).
5. [Architecture](docs/architecture/SYSTEM_ARCHITECTURE.md), [database](docs/architecture/DATABASE_DESIGN.md), [API contracts](docs/architecture/API_CONTRACTS.md), [ADRs](docs/decisions/README.md).
6. [Security threat model](docs/security/THREAT_MODEL.md), [policies](docs/policies/Healthcare_Platform_Policies.md), [draft terms](docs/legal/Healthcare_Platform_Terms_of_Use.md).
7. [Deployment](docs/operations/DEPLOYMENT.md) and [disaster recovery](docs/operations/DISASTER_RECOVERY.md).

## Proposed technology
Laravel/PHP, MySQL, Redis; React + TypeScript + Vite + Bootstrap; Tauri desktop and Capacitor mobile clients in later phases. These are architecture plans, not installed dependencies.

## Working agreement
Update `PROJECT_MAP.md` alongside each meaningful change, provide test evidence, and do not claim readiness without security, clinical, legal and operational review. The map CI verifies that a map change exists; reviewers must verify its correctness.


## Scaling, reliability and security design (draft)
- [Scalability strategy](docs/architecture/SCALABILITY_STRATEGY.md)
- [Event processing](docs/architecture/EVENT_PROCESSING.md)
- [Caching strategy](docs/architecture/CACHING_STRATEGY.md)
- [Zero trust](docs/security/ZERO_TRUST_ARCHITECTURE.md)
- [Observability](docs/operations/OBSERVABILITY.md)
- [Performance test plan](docs/testing/PERFORMANCE_TEST_PLAN.md)
- [ADR 0001: modular monolith first](docs/decisions/0001-modular-monolith-first.md)

These are design proposals; no production capacity or clinical safety claims have been verified.


## Build execution
- [Implementation Blueprint V1.0](IMPLEMENTATION_BLUEPRINT.md) — proposed repo layout, module ownership, conceptual database and API contracts, clinical state machines, security controls, M0–M7 build sequence and verification gates.
- **Current state:** documentation only; no application has been implemented or verified. Begin with blueprint Milestone M0 after approvals.


## S0 security foundation (proposed)
Start with [S0 Security Foundation](docs/security/SECURITY_FOUNDATION_S0.md), [Authorization Matrix](docs/security/AUTHORIZATION_MATRIX.md), [Data Protection Standard](docs/security/DATA_PROTECTION_STANDARD.md), [Secure SDLC](docs/security/SECURE_SDLC.md), [Incident Response](docs/security/INCIDENT_RESPONSE_PLAN.md), [Security Test Matrix](docs/security/SECURITY_TEST_MATRIX.md) and [ADR 0002 — Tenant Isolation](docs/decisions/0002-tenant-isolation.md). All are drafts pending accountable approval; security controls and tests have **not** been implemented.


## Quality engineering and testing
See [Comprehensive Test Strategy](docs/quality/TEST_STRATEGY.md), [Mandatory Quality Gates](docs/quality/QUALITY_GATES.md), [Evidence Ledger](docs/quality/TEST_EVIDENCE.md) and [Requirement Traceability](docs/quality/REQUIREMENT_TRACEABILITY.md). Repository contract checker: `python scripts/quality_gate.py --strict`; unit checks: `python -m unittest discover -s tests -p 'test_quality_gate.py' -v`. These are **not** Laravel/React, clinical, security or load tests. Full application testing begins with M0 code.
