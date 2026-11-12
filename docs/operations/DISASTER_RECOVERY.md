# Disaster Recovery — Draft

**Status:** Planning only; no backup or restore test has been performed.

Provisional targets from the master specification: RTO <= 60 minutes and RPO <= 5 minutes, subject to feasibility and approval. Define data classification, encrypted backup cadence, immutable/off-site copies, key recovery, restoration order (database, object storage, queues, configuration), point-in-time recovery, cross-tenant integrity validation, evidence retention, incident communication and recurring restore drills.

No recovery objective is considered met until timed restoration exercises prove it.

## V2 design
The detailed proposed architecture, recovery procedures, failure-mode matrix and HA-001–HA-014 test plan are in [High Availability, Business Continuity & Disaster Recovery V2](HIGH_AVAILABILITY_BCP_DR_V2.md). This draft remains a historical summary; **no failover, backups or restoration have been implemented or verified**.

## PostgreSQL correction
Use PostgreSQL physical backups, WAL archive and PITR instead of any MySQL/binlog recovery design. See `POSTGRESQL_PITR_IMPLEMENTATION_PLAN.md`. No restore drills have been run.
