-- Run as schema owner after migrations. Create li_app LOGIN with credentials
-- supplied through your secret manager BEFORE applying this file.
\set ON_ERROR_STOP on
BEGIN;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO li_app;
-- Replace old table-wide write permissions, not merely add column grants.
-- Invitation registration creates an ordinary identity; status and counters
-- use schema defaults. No runtime changes to email, verification or status.
REVOKE INSERT, UPDATE ON users FROM li_app;
REVOKE INSERT (id, status, security_version, created_at, updated_at, email, password,
 email_verified_at, remember_token, mfa_secret, mfa_pending_secret, mfa_confirmed_at,
 mfa_last_step, recovery_codes, recovery_generation),
 UPDATE (id, status, security_version, created_at, updated_at, email, password,
 email_verified_at, remember_token, mfa_secret, mfa_pending_secret, mfa_confirmed_at,
 mfa_last_step, recovery_codes, recovery_generation) ON users FROM li_app;
GRANT SELECT ON users TO li_app;
GRANT INSERT (id, email, password, email_verified_at, created_at, updated_at) ON users TO li_app;
GRANT UPDATE (password, remember_token, mfa_secret, mfa_pending_secret, mfa_confirmed_at,
 mfa_last_step, recovery_codes, security_version, updated_at) ON users TO li_app;
-- Scoped recovery is deliberately unavailable to the normal runtime.
REVOKE ALL ON scoped_recovery_tokens, scoped_recovery_requests, recovery_mode_state,
 mfa_recovery_cases, mfa_recovery_decisions FROM li_app, PUBLIC;
GRANT SELECT, INSERT, UPDATE, DELETE ON sessions, cache, cache_locks TO li_app;
-- Laravel's database broker replaces tokens using DELETE + INSERT.
-- UPDATE of token metadata would allow stale bindings to be rewritten.
REVOKE INSERT, UPDATE ON password_reset_tokens FROM li_app;
REVOKE INSERT (email, token, created_at, user_id, security_version, recovery_generation),
 UPDATE (email, token, created_at, user_id, security_version, recovery_generation) ON password_reset_tokens FROM li_app;
GRANT SELECT, DELETE ON password_reset_tokens TO li_app;
GRANT INSERT (email, token, created_at) ON password_reset_tokens TO li_app;
-- SELECT FOR UPDATE requires UPDATE on at least one column; a trigger
-- denies every actual row update, including email.
GRANT UPDATE (email) ON password_reset_tokens TO li_app;
GRANT SELECT ON platform_role_assignments, permissions, oidc_subject_links TO li_app;
-- The HTTP runtime only observes the authoritative login mode and generation.
REVOKE ALL ON web_login_mode_state FROM li_app, PUBLIC;
REVOKE INSERT (id, mode, epoch), UPDATE (id, mode, epoch), REFERENCES (id, mode, epoch)
 ON web_login_mode_state FROM li_app, PUBLIC;
GRANT SELECT ON web_login_mode_state TO li_app;
-- These grants predate the Stage 3 runtime catalog check. Remove unexpected
-- destructive table privileges before reapplying the existing allowlist.
REVOKE DELETE, TRUNCATE, REFERENCES, TRIGGER ON organizations, organization_modules,
 organization_memberships, branches, membership_branch_access, roles, role_permissions,
 role_assignments, organization_invitations, notification_outbox, provisioning_requests FROM li_app;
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

COMMIT;
