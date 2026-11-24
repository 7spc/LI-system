-- Run as schema owner after migrations. Create li_app LOGIN with credentials
-- supplied through your secret manager BEFORE applying this file.
\set ON_ERROR_STOP on
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO li_app;
GRANT SELECT, INSERT, UPDATE ON users TO li_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON sessions, cache, cache_locks, password_reset_tokens TO li_app;
GRANT SELECT ON platform_role_assignments, permissions, oidc_subject_links TO li_app;
GRANT SELECT, INSERT, UPDATE ON organizations, organization_modules, organization_memberships,
 branches, membership_branch_access, roles, role_permissions, role_assignments,
 organization_invitations, notification_outbox, provisioning_requests TO li_app;
GRANT INSERT ON audit_events TO li_app;
-- No ownership, BYPASSRLS, superuser, role membership, DDL, audit modification,
-- platform-role writes or permission-catalog writes are granted to li_app.

GRANT SELECT, INSERT, UPDATE, DELETE ON recovery_requests TO li_app;
ALTER ROLE li_app SET statement_timeout = '5s';
ALTER ROLE li_app SET lock_timeout = '2s';
ALTER ROLE li_app SET idle_in_transaction_session_timeout = '30s';

-- Shared non-clinical geography reference catalog; owner-managed only.
GRANT SELECT ON countries, governorates, districts, subdistricts TO li_app;
