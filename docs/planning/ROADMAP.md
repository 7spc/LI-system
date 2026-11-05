# LI-system Roadmap — Planning baseline

**Current verified state:** Documentation and governance only; no application code, builds or clinical acceptance verified.

| Phase | Goal | Status | Exit evidence |
|---|---|---|---|
| 0 | Approve scope, clinical workflows, security/privacy assumptions | In progress | Signed requirements and decisions |
| 1 | Repository scaffolding, CI, auth and tenant isolation | Not started | Running app, tests, threat-model review |
| 2 | Patient registry, catalog, orders and specimen workflow | Not started | End-to-end tests and clinical review |
| 3 | Result entry, verification, approval, reporting | Not started | Clinical safety and amendment tests |
| 4 | Analyzer adapters, QC, notifications, billing | Not started | Integration and failure-mode tests |
| 5 | Patient/doctor access, mobile and desktop surfaces | Not started | Security and accessibility tests |
| 6 | Hardening, load, backup restore, rollout | Not started | Measured SLOs and release sign-off |

Dependencies: phases can overlap only where interfaces are approved. Maintain the authoritative implementation/evidence state in `PROJECT_MAP.md`; update this roadmap when sequencing changes.
