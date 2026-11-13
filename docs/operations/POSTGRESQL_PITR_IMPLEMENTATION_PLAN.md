> Current update (2026-11-13): actual Laravel IAM migrations/RLS and a disposable physical backup/WAL/PITR drill now exist. See [foundation runbook](../../backend/docs/FOUNDATION.md) and [test evidence](../quality/TEST_EVIDENCE.md). Production backup, failover and recovery remain unconfigured/unverified. The original planning record follows.

# PostgreSQL physical backup, WAL and PITR implementation contract
**Status:** Not implemented. Complements encrypted pg_dump prototype; do not mistake logical dump for PITR.

## Backup pipeline
1. Pin PostgreSQL version and choose managed PITR or supported physical backup tool (e.g., pgBackRest) with continuous WAL archiving, retention and immutable offsite encrypted repository.
2. Configure replication slots/WAL retention with disk-capacity alerts; verify archive_command/archive_timeout or provider-native equivalents.
3. Record backup manifests, system identifier, timeline, LSN, start/stop timestamps, WAL continuity, checksum, encryption key reference and storage destination.
4. Protect backup credentials and key custody independently of production; separate account and deletion protection.
5. Test PITR to selected timestamps in isolated clean environment. Verify tenant RLS and composite FK integrity, role revocations, clinical result versions, audit and object storage references.
6. Capture measured RTO/RPO at representative scale, including WAL replay and object restoration. No guaranteed five-minute RPO without continuous verified archive.
7. Implement alerting for failed/stale backup, WAL gaps, archive lag, retention exhaustion, immutable storage changes and restore failure.

## Failover
Use one fenced PostgreSQL writer, health-checked standbys and documented promotion/quorum policy. Never blindly promote an asynchronously lagging replica; quantify possible acknowledged-write loss. Test network partition and old-primary rejoin.

## Acceptance evidence
PGDR-001 physical backup restores; PGDR-002 WAL continuity; PGDR-003 timestamp PITR; PGDR-004 tamper-resistant offsite copy; PGDR-005 key recovery; PGDR-006 failover single writer; PGDR-007 tenant isolation after restore; PGDR-008 clinical and audit reconciliation. **All unexecuted.**
