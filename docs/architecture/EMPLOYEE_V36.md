# V36 · Employee self-service

Base 43467f04cbd09055afbb3963967fab3550f28628. Local synthetic use. Back up database and application key before migration 000011. Restore matching database and application for rollback.

The laboratory workspace exposes بوابتي الشخصية for eligible active staff. The portal checks tenant, term, organization realm, session and exactly one active staff membership before LIS duty resolution. No LIS duty is required or assigned. The personal handler rejects submitted member identifiers and restricts actions to clock in/out, leave request, message acknowledgement and own approved payslip download. It replays encrypted tenant HR events on the server and selects the authenticated member's records before constructing personal views. Requests use existing freshness and write lock rules.

HR must create the employment profile before attendance or leave. Server timestamps are authoritative. The live display uses the device clock in Baghdad time. Leave, shift and attendance records are shared with HR. Direct notices are created in the HR employee card. Shift changes and decisions appear on page refresh. No background push. Internal approval notes are not sent to staff.

Payslips use the historical profile at preparation, stored breakdown and approval timestamp. Reversal blocks new downloads. Previously saved copies cannot be recalled. The existing Docker WeasyPrint renderer provides PDF, with a printable page fallback. No bank transfer or official certification.

NOT RUN. Deferred checks include upgrade, no-duty staff, duplicate and paused memberships, different accounts and labs, forged member references, HR-only actions, concurrent attendance, shift cancellation, leave decisions, reversed payroll, notification isolation, Arabic PDF, mobile layout and restore.
