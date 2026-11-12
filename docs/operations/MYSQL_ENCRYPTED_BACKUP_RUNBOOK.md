# MySQL encrypted backup prototype — operator runbook

**Status: development-only implementation, NOT deployed, restored or proven PITR.** This script creates a single-database logical MySQL dump streamed directly into `age` encryption. No plaintext dump is intentionally written to disk. It is not a substitute for managed physical backups, binlog archiving, replication, immutable offsite storage, or restore tests.

## Preconditions
- Isolated backup runner with `mysqldump` and `age` installed, network access to approved MySQL source, trusted filesystem with restricted access, and monitored free space.
- Dedicated least-privilege backup user with appropriate MySQL dump privileges; secret supplied via a 0600 client defaults file outside Git and outside web root.
- Approved recipient public key and independently recoverable private decryption key. Use a managed secret/key custody workflow.
- Backup source, consistency semantics, and read-only permissions reviewed; `--single-transaction` provides a consistent snapshot for transactional tables only. Concurrent DDL and non-transactional tables can invalidate consistency.
- Pre-existing trusted destination directory with restrictive filesystem permissions; verify that destination is not shared with untrusted writers.

## Example (development)
```bash
python3 scripts/reliability/mysql_encrypted_backup.py \
  --database li_system \
  --defaults-file /secure/mysql-backup.cnf \
  --age-recipient 'age1REPLACE_WITH_VALID_PUBLIC_RECIPIENT' \
  --destination /secure/encrypted-backups
```
The example recipient is a placeholder; supply an actual validated public recipient. The script emits an encrypted `.sql.age` and matching JSON manifest. Feed manifest to `check_backup.py` using the same destination and an approved freshness threshold.

## Required production hardening (not delivered)
1. Use a supported MySQL/Percona version and tested `mysqldump` flags; version-specific GTID behavior must be verified. Record binlog coordinates/GTID safely and independently.
2. Archive MySQL binary logs continuously to immutable, encrypted, separate-account storage and implement verified point-in-time replay; **this repository does not implement PITR**.
3. Publish encrypted artifact + manifest to immutable offsite storage, with signed/authenticated manifest and protected deletion. Local checksums alone do not detect an attacker who can modify both.
4. Test decrypt and restore in an isolated non-production database with synthetic or approved de-identified data, check schema, row counts, tenant isolation, audit continuity and clinical integrity.
5. Define job locking, retention, backup cadence, alerts, key rotation, audit, disaster recovery access, capacity and secure disposal of partial files.
6. Avoid passing secret keys or passwords in command-line arguments; keep the private age identity offline or in a protected key service.
7. Do not rely on this prototype for the stated RTO <=60 min or RPO <=5 min without full-scale timed restore drills.

## Safety
Never run restore commands against production. Backup files contain sensitive patient information even when encrypted. Failed dumps remove partial encrypted files and do not publish a success manifest. Successful completion of the script is not proof of restorable data.
