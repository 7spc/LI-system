# V28.8 · Laboratory specimen settings
Base b660152d87038675c7b94a511f8e3f40e3250217. Local synthetic use only. Back up database and application key before forward migration 000005. Restore matched code and database to roll back.

Managers select one or more of seven fixed types in each existing assay's catalogue form. Saving increments its price revision, so stale bookings may require price refresh. Old unconfigured assays require a manager save before new labels. The latest type list applies at issue, including for pending orders. Disabled assays retain their specimen rules for outstanding orders. Existing labels and reprints retain their previous scope. No clinical defaults or automatic compatibility recommendations.

Both UI and server check each selected assay. The issue event records the applied revisions. NOT RUN. Deferred local checks include upgrade, tenant isolation, stale form, overlapping lists, unconfigured assay, old label reprint and booking refresh.
