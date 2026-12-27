# V35 · Laboratory human resources

Base 1cdb64c46710516bb4e31bef0b5b4178dc7890b4. Local synthetic records only. Before migration 000010 back up database and application key. Restore the matching database, key and application to roll back.

Managers enter الموارد البشرية from reception. Assign the HR duty in role settings. It replaces the employee's earlier LIS duty. The eligible active staff membership is the file key. HR sees team salary information, maintains contracts except their own, records attendance on behalf of staff, schedules shifts and prepares leave and payroll requests. Managers decide requests and cannot approve their own. No staff self-service or mandatory separate preparer. Store signed files separately in the administrative library. Contract records store references and terms.

Attendance uses server time. Hours include elapsed time without breaks. Shift clashes and leave approvals are checked against current schedules. HR must resolve conflicts manually. Contract alerts cover the coming 30 days and expired contracts. The current salary metric is grouped by entitlement month, net of reversed payroll entries.

Pay is full base plus manual bonus minus manual deductions. No automatic proration, tax, overtime, bank transfer or statutory computation. Confirm only after external payment. Approval and expense are posted together under the laboratory lock. One pending or paid payroll per membership and month. Reverse its linked expense from finance to void and reprepare. A separate manually recorded salary expense is not automatically matched. Avoid double entry.

Encrypted event payloads, per-tenant forced row policies, role and freshness checks, audit and startup guard follow the local workspace. Full history replay is intended for local volumes. NOT RUN. Deferred checks include upgrade, permissions, tenancy, stale forms, overlap, suspended staff, reversal and resubmission, simultaneous approvals, accounting reconciliation, layout and restore.
