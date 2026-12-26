# V28.3 · Reception dispatch
Base b002c1391f0cc5bf823497ea05f2dcb047652942. Local synthetic records only. Existing S0 and ADR gates remain.

LisDemoController still resolves the tenant, session, role and write lock. ReceptionCommands handles reception POST inside that transaction before queue counts or patient reads. Exactly one string selector is required. Opening a visit uses the imported Laravel validator and reads only the current laboratory. The next desk GET consumes the patient reference and audits access. No route, database or storage migration.

Deferred local verification (NOT RUN) should cover desk opening a valid visit, missing and cross-lab visits, label-only staff rejection, mixed and array selectors, stale sessions, and the other five form selectors. Confirm queue polling still returns a private stamp. Retain the previous archive, backup and application key.
