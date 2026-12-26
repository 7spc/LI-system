# V28 · Local foundation

Base 510d981434ed38d9c8a73c99c35d9a74db5d0899. The ordinary Laravel migrations still run first. After local registration and subscription bootstrap, local-dev/run.py runs php artisan migrate --path=database/lis/migrations. Three forward-only PostgreSQL migrations adopt the existing workspace, appointment and mobile objects under their original names. Laravel records successful migrations and handles each transaction. Previous psql fixture paths intentionally stop stale runners. New schema changes must use new migrations.

The application catalogue is shared by the portal and LIS. Registry lookup and creation use the same organisation key, normalisation and encryption for manual registration and booking check-in. This preserves the existing matching limitations. No automated merge or new patient authorization policy.

Before upgrade, run the previous package's BACKUP.cmd, record the backup volume and keep matching code and app key. Stop the previous app. Start V28 against the same local volume. Never use migrate:fresh or remove the volume. For rollback restore a matching backup to a separate volume and run its matching version. Do not downgrade in place.

NOT RUN. Pending acceptance includes a fresh install, V27 restore to isolated storage, comparing counts and encrypted-record reads, repeat boot with zero pending LIS migrations, failed migration recovery, tenant denial, staff revocation, booking lookup parity and rollback. The designated local database, fixture_admin, phase-one helpers and local browser gateway remain required. Production schema, permission changes and clinical approval are outside this increment.
