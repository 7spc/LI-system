# V28.2 · Service and runtime boundaries

Base 54c9313a999033aac8acca55a18a3a5fe936d952. Laravel resolves separate booking, intake, patient form, results and operations handlers. The results handler receives the report handler. They are internal request handlers under the existing tenant transaction and write lock, without new public routes. Catalogue data comes from the shared domain class.

RuntimeBoundary centralises local application checks for the patient and laboratory controllers. Existing S0 restrictions, local registration helpers and fixture roles remain required. The local runner now connects as li_app after migration and before opening the HTTP listeners. It rejects elevated runtime roles, missing or unprotected tables, absent role policies, and unexpected destructive grants across 20 tables. This is a structural guard. It cannot prove correct policy predicates, session behaviour or clinical safety.

No schema change from V28.1. Back up data and application key before updating. If startup fails, preserve the volume, inspect the reported relation or role and restore the matching known version. Never grant admin rights to the runtime or disable RLS to fix startup.

NOT RUN. Pending isolated checks include fresh and upgraded databases, deliberate invalid role and policy configurations, tenant separation, role revocation, training separation, intake, booking, report approvals and restore. No production release.
