# V43 · Local Docker operations

Synthetic data only. No migrations or new network ports. Rebuild with START.cmd. This is a trusted Docker operator tool outside the lab and web roles. Anyone with Docker access or the same container UID is trusted. Do not share that access with staff.

## Operations

Run CONTROL.cmd, choose A or E, refresh with 1. The console uses a mode 0600 Unix socket. It displays the latest 100 recent database sessions including anonymous records (30 minute window), currently paired Android clients, the latest 15 filtered event names in UTC, free space and volatile gateway error counts. No payload, cookie, patient name, actor ID or push key is printed. Counts reset on restart. Infrastructure probes check ports, PHP process and a database query each minute. On refresh the existing LIS runtime SQL guard runs under li_app. It checks role and table safeguards, not actual cross-tenant data access.

Select 2 or 3, enter the displayed handle or all, then YES. Session deletion and device unpairing are distinct. For full local sign-out use both after pausing writes. Already accepted requests may finish. Revocation requests are audited by scope, without identifying the individual Docker operator. Re-pair with PAIR-ANDROID.cmd. No new SQL grants.

## Cold recovery

1. Use BACKUP.cmd in the same volume environment as START.cmd. It stops the app. Record the volume name and restart manually. Backups contain secrets and inbox state. Keep Docker storage private. A local volume cannot protect against host loss.
2. RESTORE.cmd lists candidate names. Choose a trusted completed backup. SHA-256 covers relative file paths and contents before and after copying. A stored digest detects accidental changes, not malicious replacement. Missing manifests show a warning and provide copy consistency only. Never rely on an unexpected missing manifest.
3. Use the printed LI_PILOT_VOLUME command and START.cmd in that same command window. The destination is new. First startup clears restored sessions before listening. Keep the original volume. To revert, stop the restored service, restore the original environment variable and restart. Keep using the correct environment for subsequent backups.

## Deferred

No tests or builds run. Exercise interrupted and corrupt copies, legacy restores, concurrent revocation, isolation across two labs, mobile long polling, secret redaction, bilingual rendering, alert counters and recovery after service failure in disposable environments. Full UI translation coverage and production readiness remain unverified.
