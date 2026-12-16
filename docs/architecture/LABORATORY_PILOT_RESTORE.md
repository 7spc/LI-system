# Populated laboratory pilot logical restore

Starting from the draft #65 activation journey, run as an ordinary developer:
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade --restore`.
This command owns both temporary loopback PostgreSQL clusters and never
connects to existing project infrastructure or uses real lab/patient data.

- The source fixture runs both activation paths so the backup is not an
  empty schema. Recreate the expected roles with a distinct password in a
  separate cluster. Restore the custom logical archive in one transaction
  with owner/ACL metadata retained. Do not transfer cluster passwords.
- Compare normalized fingerprints for 18 durable tables, including both
  approved subscription starts, first- and second-lab membership, credentials
  and audit records. Verify the recovered ledger is still immutable and
  that the default runtime is still bound by row-level access.
- Exclude old sessions, caches and password-reset broker rows; restore with
  workers stopped. In the fixture only, start a fresh login generation and
  exercise the real organization login after restore. Reject using the old
  TOTP step, require fresh MFA, permit the two approved labs, and deny an
  unrelated tenant and the platform queue. Destroy both disposable clusters
  and the archive after the test.

This is not proof of production RPO, RTO, WAL/PITR or multi-node failover.
Before a real restore, require an authorized rollback window and recovery
point, secure archival keys and a read/write fence. Reconcile actions and
mail/outbox state after the chosen recovery point, independently revoke
expired and superseded sessions/tokens across the rollout, and preserve
audit history. Rehearse worker drain, monitored cutover and rollback on the
approved infrastructure before turning anything on.
