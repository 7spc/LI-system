# V33 · Laboratory quality desk
Base 1e9bb2833b67078e8b490e5c2fc86d5befdf5318. Local synthetic data only. Back up the application key and database before forward migration 000008. Restore matching source, key and database to roll back.

The manager opens الجودة QC from reception and assigns the single quality duty in role settings. Assignment replaces the prior LIS duty. Quality-only members enter the desk through their usual LIS link. Manager-only actions are device registration, activation, suspension, returning corrective work and closing cases. Both roles can document calibration, checks and follow-up. This is not enforced two-person approval. No write to patient, results or stock tables.

Manual decisions only. A flag creates an open case. A documented action moves it to review. A manager can return it for further action or close it. The desk lists upcoming (seven days) and overdue dates including stopped devices. These are in-page reminders, not scheduled notifications or clinical release rules. No automated clinical validation, analyser interface or external messaging. Search filters the printed history. Avoid patient identifiers.

The existing tenant transaction and write lock protect replay and append. Encrypted event payloads, actor identifiers, request tokens, revision checks, scoped RLS, startup guard and audit records support traceability. Full history is replayed per visit, intended for local development volumes.

NOT RUN. Deferred isolated checks include migration, tenant isolation, revoked role, unauthorized POST, stale decisions, duplicate serial, suspended device, calibration dates, case lifecycle, mobile layout, reduced motion, printing and restore.
