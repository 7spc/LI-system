# Reliability implementation V1 — backup artifact verifier

**Status:** Limited executable tooling; **not** a backup system, high-availability deployment or disaster-recovery proof.

## Delivered
- `scripts/reliability/check_backup.py`: local SHA-256 and completion-time validation of a JSON backup manifest. Returns nonzero on missing, stale, corrupted or invalid artifacts. Stdlib only.
- `tests/reliability/test_backup_check.py`: synthetic-data tests for normal, tampered, stale, future-dated, missing, empty and path-traversal cases.
- GitHub Actions job runs tests on changes. It does **not** touch real backups or production data.

## Manifest format
```json
{
  "version": 1,
  "completed_at": "2026-11-12T00:00:00+00:00",
  "artifacts": [
    {"path": "mysql-backup.enc", "sha256": "64-lowercase-hex-characters"}
  ]
}
```
The backup producer must generate the manifest *after* successfully writing and fsyncing the backup, then publish both atomically to a trusted location. Never treat a manifest supplied by an attacker as trustworthy: SHA-256 alone is not authentication; protect or sign manifests separately. Use encrypted backups and independent key custody.

## Example
`python3 scripts/reliability/check_backup.py --manifest /secure/manifests/latest.json --root /secure/backups --max-age-minutes 60`

Only run against trusted backup artifacts. The verifier must run on a trusted monitoring host with read-only access; send nonzero exit codes to the alerting system. Never log PHI or secrets.

## Limitations and next steps
This checks **local bytes and timestamps only**. It cannot establish that MySQL dumps/binlogs are consistent, encrypted, recoverable, immutable, replicated, tenant-safe or within an actual RPO. A separate isolated restore exercise and application-level reconciliation are mandatory. No provider infrastructure or credentials are configured; S0/ADR approvals remain open. Next: select infrastructure, implement backup creation + binlog archiving, managed HA DB, secure key handling, isolated restoration, and timed failover drills.
