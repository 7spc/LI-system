# PostgreSQL encrypted logical backup prototype

**Status: prototype, no real PostgreSQL backup or restoration verified.** Uses `pg_dump --format=custom` streamed to `age` encryption and produces a local checksum manifest. Does **not** implement PostgreSQL PITR.

## Usage
Requires installed `pg_dump` and `age`, a dedicated least-privilege database backup account, a trusted protected destination and an age recipient public key. Supply PostgreSQL credentials via protected `PGPASSFILE` (0600) or managed secret injection, not command-line passwords.

```bash
python3 scripts/reliability/postgres_encrypted_backup.py --database li_system --age-recipient "$AGE_PUBLIC_RECIPIENT" --destination /secure/backups
python3 scripts/reliability/check_backup.py --manifest /secure/backups/<generated>.manifest.json --root /secure/backups --max-age-minutes 60
```

### Mandatory next steps
1. Implement and verify PostgreSQL physical base backups with `pg_basebackup` or a proven managed backup tool, continuous WAL archiving, and PITR configuration; ensure backup/WAL timeline consistency.
2. Test decryption and `pg_restore` in an isolated PostgreSQL environment, and separate physical backup+WAL recovery. Check tenant isolation, clinical state and audit continuity.
3. Upload encrypted artifacts to immutable offsite storage with authenticated manifests, separate credentials, protected encryption keys and retention policy.
4. Validate recovery at realistic scale and record measured RTO/RPO. Do not claim the provisional 60-minute RTO or 5-minute RPO is achieved.
5. Review SQL identifier/connection policy, concurrency, cancellation, filesystem trust and backup process hardening before production.
