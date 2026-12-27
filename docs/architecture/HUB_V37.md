# V37 · Laboratory task and notification centre
Base f940ebfd962134826c85a8b0bfb9adc181dfe1aa. Synthetic local use only. Back up database and key before forward migration 000012. Restore matching database and application to roll back.

Open الإشعارات والمهام in the laboratory workspace. The badge is open tasks plus visible source counts, not unique patients or an unread inbox. Opening a source does not dismiss a pending action. The visible hub polls aggregate counts and task revisions every minute. It prompts for refresh to preserve edits. This is not push delivery.

Manager sees all team tasks and operational categories. Desk sees pending bookings and issued samples awaiting receipt. Labels sees those samples. Reviewers see latest review submissions. Result staff see returned items for their section. Inventory is manager-only. QC shows open cases and seven-day calibration warnings. Archive counts shared documents only for archive staff. HR counts pending leave, payroll and contract dates. Staff see only their personal unread HR events and own assignments. No LIS duty is required for personal tasks. Links retain the destination's checks. Task text must not contain patient data, credentials or salaries. Assignment grants no module permissions.

Manager assigns to active staff and can cancel. Assignee starts and submits. Manager closes or returns for resubmission. Encrypted append-only task history uses organization scope, membership filtering, revision and token checks, audit and the lab transaction lock. Reassign by cancelling and creating a new task. Full tenant ledger replay needs load measurement before scaling.

NOT RUN. Pending isolated checks include upgrade, cross-tenant and staff isolation, private documents, inactive staff, revocation, duplicate submissions, count parity, date boundaries, polling, mobile layout, reduced motion and rollback.

## Remaining release work
Reconcile the older handoff stage table with current code and ADR gates. Separate local fixture dependencies from production. Establish patient identity and report access acceptance, domain/email delivery and Android release configuration. Complete independent security and clinical review, restore rehearsals, monitoring, acceptance and branch review. This increment does not establish release readiness.
