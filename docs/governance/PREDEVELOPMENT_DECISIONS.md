# Predevelopment decision and accountability register
**Status:** Open, owner assignments and signatures required. Never substitute AI authorship for clinical/legal/security approval.
| Area | Accountable role | Named person | Required approval | Status |
|---|---|---|---|---|
| Engineering architecture | Engineering lead | UNASSIGNED | Repo layout, Laravel boundaries, database | BLOCKED |
| Security and threat model | Security lead | UNASSIGNED | MFA, session lifecycle, isolation and incident controls | BLOCKED |
| Clinical safety | Licensed laboratory/clinical director | UNASSIGNED | Result lifecycle, QC, thresholds, patient matching, downtime | BLOCKED |
| Privacy and Iraqi legal obligations | Qualified privacy/legal reviewer | UNASSIGNED | Residency, retention, consent, access and breach response | BLOCKED |
| Operations and recovery | Operations lead | UNASSIGNED | SLO, backup, restore, incident runbooks | BLOCKED |
| Product scope | Product owner | UNASSIGNED | P0 acceptance and milestone boundaries | BLOCKED |

## Decision sequence
1. Assign real people and record dated acceptance/objections.
2. Review ADR 0002 tenant isolation and ADR 0003 engine comparison with CI evidence.
3. Approve canonical layout and the session/MFA/authorization matrices in S0.
4. Map every P0 requirement to executed test artifacts before clinical release.
5. Approve data residency, hosting, retention and hardware compatibility.
6. Do not permit live patient data until all applicable gates pass.

## Architecture layout proposal
Use `apps/api` for Laravel, `apps/web` for React/Vite, `packages/contracts` for OpenAPI schemas, `packages/ui` for shared design system, `infra` for container/deployment files, `tests` for cross-system tests, `docs` for governance. Backend bounded contexts: Identity, Tenancy, Patients, Catalog, Orders, Specimens, Results, Reports, Devices, Notifications, Billing, Inventory, Audit. This is a **proposal**; reconcile blueprint conflicts before scaffolding.

## M0/M1 implementation blockers
Low-risk scaffolding can begin. Patient data tables, clinical authorization and production deployment remain blocked until named reviewers resolve S0 and ADRs.
