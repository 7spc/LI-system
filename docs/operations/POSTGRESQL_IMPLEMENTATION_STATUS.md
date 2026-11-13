> Current update (2026-11-13): actual Laravel IAM migrations/RLS and a disposable physical backup/WAL/PITR drill now exist. See [foundation runbook](../../backend/docs/FOUNDATION.md) and [test evidence](../quality/TEST_EVIDENCE.md). Production backup, failover and recovery remain unconfigured/unverified. The original planning record follows.

# PostgreSQL integration status

**Delivered:** PostgreSQL 16 disposable-CI integration fixture checking a non-owner runtime role, FORCE RLS, missing tenant context, scoped visibility, cross-tenant insert denial, tenant-aware composite foreign key rejection and SET LOCAL transaction cleanup. No PHI used.

**Not delivered:** actual Laravel bootstrap and PostgreSQL connection configuration; runtime tenant-context middleware/transaction boundary; RLS migrations for real IAM and clinical tables; application/DB role provisioning; encrypted physical base backups; WAL archiving; PITR; production HA; actual restore or measured RTO/RPO.

**Caution:** The earlier IAM migration is a schema draft with no RLS and must not be used for PHI. The synthetic test is not proof of all-table RLS coverage or real-world connection-pool safety.

**Next gates:** approve schema and role model; implement Laravel bootstrap and transactional tenant context; migrate IAM and clinical tables with RLS; execute negative integration tests under runtime role; choose backup provider/tool and test isolated physical restore plus WAL replay; perform timed failover drill.
