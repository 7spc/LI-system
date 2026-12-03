# LI-System

Multi-tenant laboratory system under development, using Laravel/PHP and **PostgreSQL**. The non-clinical foundation now includes session authentication, MFA, invitation-based onboarding, tenant authorization/RLS, audit records and executable integration/recovery tests. Clinical modules are not implemented or approved for patient data.

- [Foundation setup, API paths and security boundaries](backend/docs/FOUNDATION.md)
- [Agent handoff — current status and next safe task](AGENT_HANDOFF.md)
- [Current project map](PROJECT_MAP.md)
- [Stage 4 main admin registration design (planning only)](docs/architecture/STAGE4_REGISTRATION_DESIGN.md)
- [Stage 4 registration policy decisions (proposed)](docs/architecture/STAGE4A_REGISTRATION_POLICY_REVIEW.md)
- [Stage 3 readiness and open gates (draft branch)](docs/architecture/STAGE3_H7_READINESS_REGISTER.md)
- [Executed verification evidence](docs/quality/TEST_EVIDENCE.md)
- [Engineering rules](AGENTS.md) and [change checklist](FEATURE_CHECKLIST.md)
- [Master requirements](docs/specifications/Healthcare_Platform_Master_Specification_V1.md)
- [Architecture blueprint](IMPLEMENTATION_BLUEPRINT.md) — historical proposed plan; current code and project map establish implementation status

Install locked PHP dependencies in `backend/` using `composer install`. Follow the setup guide for separate migration and runtime database roles. The account interface is `/identity`; this is not the complete laboratory application.

The Arabic marketing website remains in `website/` and is hosted separately by the owner. GitHub Pages and Cloudflare deployment automation are cancelled; static website validation remains enabled.

Production TLS, email delivery, worker supervision, offsite backups, measured recovery/failover, protected branches, and clinical/privacy/security approvals remain release gates. Passing tests do not establish complete security or production readiness.
