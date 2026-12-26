# V28.1 · Local workspace separation

Based on 69cb1d85410b1287cf4892cb1c1385887537a55b. No database migration after V28. Keep the same protected volume and app key. Back up before upgrade. For a V28.1-only rollback use V28 with matching storage. V27 or older requires the pre-migration backup.

The existing /lis-demo route is preserved for bookmarks. Its default view reads reception data. GET and POST with ?training=1 select a different view and command handler. Training cannot handle patient registration, bookings, financial writes, prices or role changes. It reads the shared catalogue and active prices. Reload previously opened forms before continuing.

Domain/Lis now includes WorkspaceAccess for active role resolution, role changes and freshness checks, ReceptionView for the visit queue, PriceBook for pricing, TrainingWorkspace for synthetic files and BookingDirectory for shared subscription-aware lookup. TenantAccess and the organisation transaction lock remain in the controller. No MFA timeout or subscription policy changes. The portal no longer owns directory logic.

Local-only dependencies remain in the workspace policy, database roles, subscription bootstrap and patient gateway. Do not remove those gates to enable production. Pending review includes eligibility checks for plan features and historical training table names. No independent safety approvals assumed.

NOT RUN. The existing browser smoke was adapted for separate views. Also check direct POST rejection across modes, employee revocation, foreign organisations, stale prices, session expiry, and booking slot parity before rollout.
