<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\DB;

/** Read-only effective privilege check for the existing HTTP runtime. */
final class RuntimeDatabaseBoundary
{
    public function allows(): bool
    {
        // Fixed catalog queries only. No user-selected names, no SET ROLE,
        // no elevated connection and no cached successful authorization.
        $result = DB::selectOne(<<<'SQL'
WITH identity_role AS (
    SELECT oid, rolsuper, rolbypassrls, rolcreaterole, rolcreatedb, rolreplication, rolcanlogin
    FROM pg_catalog.pg_roles
    WHERE rolname = current_user
),
read_only_tables(rel) AS (
    VALUES ('public.platform_role_assignments'::regclass),
           ('public.permissions'::regclass),
           ('public.oidc_subject_links'::regclass),
           ('public.web_login_mode_state'::regclass),
           ('public.countries'::regclass),
           ('public.governorates'::regclass),
           ('public.districts'::regclass),
           ('public.subdistricts'::regclass)
),
private_tables(rel) AS (
    VALUES ('public.scoped_recovery_tokens'::regclass),
           ('public.scoped_recovery_requests'::regclass),
           ('public.recovery_mode_state'::regclass),
           ('public.mfa_recovery_cases'::regclass),
           ('public.mfa_recovery_decisions'::regclass)
),
tenant_tables(rel) AS (
    VALUES ('public.organizations'::regclass),
           ('public.organization_memberships'::regclass),
           ('public.organization_modules'::regclass),
           ('public.branches'::regclass),
           ('public.membership_branch_access'::regclass),
           ('public.roles'::regclass),
           ('public.role_permissions'::regclass),
           ('public.role_assignments'::regclass),
           ('public.organization_invitations'::regclass),
           ('public.notification_outbox'::regclass)
),
-- These are global control records, not tenant-scoped RLS tables.
-- The existing application can insert/update but has no destructive or DDL grants.
restricted_write_tables(rel) AS (
    SELECT rel FROM tenant_tables
    UNION ALL SELECT 'public.provisioning_requests'::regclass
),
required_triggers(rel, trigger_name, function_name, trigger_type) AS (
    VALUES
        ('public.users'::regclass, 'user_recovery_generation', 'bump_user_recovery_generation', 19),
        ('public.platform_role_assignments'::regclass, 'platform_recovery_generation', 'bump_platform_recovery_generation', 31),
        ('public.platform_role_assignments'::regclass, 'platform_assignment_no_truncate', 'reject_platform_assignment_truncate', 34),
        ('public.audit_events'::regclass, 'audit_append_only', 'reject_audit_mutation', 58),
        ('public.password_reset_tokens'::regclass, 'legacy_recovery_bind_insert', 'bind_legacy_recovery_token', 7),
        ('public.password_reset_tokens'::regclass, 'legacy_recovery_no_update', 'reject_legacy_recovery_update', 19),
        ('public.recovery_mode_state'::regclass, 'recovery_mode_transition_guard', 'guard_recovery_mode_state', 27),
        ('public.recovery_mode_state'::regclass, 'recovery_mode_no_truncate', 'guard_recovery_mode_state', 34),
        ('public.web_login_mode_state'::regclass, 'web_login_mode_transition_guard', 'guard_web_login_mode_state', 27),
        ('public.web_login_mode_state'::regclass, 'web_login_mode_no_truncate', 'guard_web_login_mode_state', 34),
        ('public.mfa_recovery_cases'::regclass, 'mfa_recovery_cases_immutable', 'reject_mfa_recovery_history_mutation', 27),
        ('public.mfa_recovery_cases'::regclass, 'mfa_recovery_cases_no_truncate', 'reject_mfa_recovery_history_mutation', 34),
        ('public.mfa_recovery_decisions'::regclass, 'mfa_recovery_decisions_immutable', 'reject_mfa_recovery_history_mutation', 27),
        ('public.mfa_recovery_decisions'::regclass, 'mfa_recovery_decisions_no_truncate', 'reject_mfa_recovery_history_mutation', 34),
        ('public.mfa_recovery_decisions'::regclass, 'mfa_recovery_decision_guard', 'guard_mfa_recovery_decision', 7)
)
SELECT (
    current_user = session_user
    AND r.rolcanlogin AND NOT (r.rolsuper OR r.rolbypassrls OR r.rolcreaterole OR r.rolcreatedb OR r.rolreplication)
    AND NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_roles other_role
        WHERE other_role.oid <> r.oid AND pg_has_role(current_user, other_role.oid, 'MEMBER')
    )
    AND NOT has_schema_privilege(current_user, 'public', 'CREATE')
    AND NOT has_database_privilege(current_user, current_database(), 'CREATE')
    AND NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_class c
        JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relowner = r.oid
    )
    AND NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_proc p
        JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
        WHERE n.nspname = 'public' AND p.proowner = r.oid
    )
    AND NOT has_table_privilege(current_user, 'public.users', 'INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
    AND NOT has_any_column_privilege(current_user, 'public.users', 'REFERENCES')
    AND NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_attribute a
        WHERE a.attrelid = 'public.users'::regclass AND a.attnum > 0 AND NOT a.attisdropped
          AND (
              (a.attname NOT IN ('id','email','password','email_verified_at','created_at','updated_at')
               AND has_column_privilege(current_user, a.attrelid, a.attnum, 'INSERT'))
              OR
              (a.attname NOT IN ('password','remember_token','mfa_secret','mfa_pending_secret','mfa_confirmed_at',
                                 'mfa_last_step','recovery_codes','security_version','updated_at')
               AND has_column_privilege(current_user, a.attrelid, a.attnum, 'UPDATE'))
          )
    )
    AND has_table_privilege(current_user, 'public.web_login_mode_state', 'SELECT')
    AND NOT EXISTS (
        SELECT 1 FROM read_only_tables t
        WHERE has_table_privilege(current_user, t.rel, 'INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
           OR has_any_column_privilege(current_user, t.rel, 'INSERT,UPDATE,REFERENCES')
    )
    AND NOT EXISTS (
        SELECT 1 FROM private_tables t
        WHERE has_table_privilege(current_user, t.rel, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
           OR has_any_column_privilege(current_user, t.rel, 'SELECT,INSERT,UPDATE,REFERENCES')
    )
    AND NOT has_table_privilege(current_user, 'public.password_reset_tokens', 'INSERT,UPDATE,TRUNCATE,REFERENCES,TRIGGER')
    AND NOT has_any_column_privilege(current_user, 'public.password_reset_tokens', 'REFERENCES')
    AND NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_attribute a
        WHERE a.attrelid = 'public.password_reset_tokens'::regclass AND a.attnum > 0 AND NOT a.attisdropped
          AND (
              (a.attname NOT IN ('email','token','created_at')
               AND has_column_privilege(current_user, a.attrelid, a.attnum, 'INSERT'))
              OR (a.attname <> 'email' AND has_column_privilege(current_user, a.attrelid, a.attnum, 'UPDATE'))
          )
    )
    AND NOT has_table_privilege(current_user, 'public.audit_events', 'SELECT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
    AND NOT has_any_column_privilege(current_user, 'public.audit_events', 'SELECT,UPDATE,REFERENCES')
    AND has_table_privilege(current_user, 'public.audit_events', 'INSERT')
    AND NOT EXISTS (
        SELECT 1 FROM restricted_write_tables t
        WHERE has_table_privilege(current_user, t.rel, 'DELETE,TRUNCATE,REFERENCES,TRIGGER')
           OR has_any_column_privilege(current_user, t.rel, 'REFERENCES')
    )
    AND NOT EXISTS (
        SELECT 1 FROM tenant_tables t JOIN pg_catalog.pg_class c ON c.oid = t.rel
        WHERE NOT c.relrowsecurity OR NOT c.relforcerowsecurity
    )
    -- Require the reviewed single-policy shape. Extra permissive policies
    -- can combine with OR and silently defeat otherwise enabled RLS.
    AND NOT EXISTS (
        SELECT 1 FROM tenant_tables t
        WHERE (SELECT count(*) FROM pg_catalog.pg_policy p WHERE p.polrelid = t.rel) <> 1
           OR NOT EXISTS (
               SELECT 1 FROM pg_catalog.pg_policy p
               WHERE p.polrelid = t.rel AND p.polname = 'tenant_scope'
                 AND p.polcmd = '*' AND p.polpermissive
                 AND p.polroles = ARRAY[0]::oid[]
                 AND p.polqual IS NOT NULL AND p.polwithcheck IS NOT NULL
           )
    )
    -- Check presence, firing mode, event/level and function identity.
    -- This does not attest to the SQL body of a function or policy.
    AND NOT EXISTS (
        SELECT 1 FROM required_triggers expected
        WHERE NOT EXISTS (
            SELECT 1 FROM pg_catalog.pg_trigger t
            JOIN pg_catalog.pg_proc p ON p.oid = t.tgfoid
            JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
            WHERE t.tgrelid = expected.rel AND t.tgname = expected.trigger_name
              AND NOT t.tgisinternal AND t.tgenabled IN ('O', 'A')
              AND t.tgtype = expected.trigger_type
              AND n.nspname = 'public' AND p.proname = expected.function_name
        )
    )
) AS allowed
FROM identity_role r
SQL);

        return $result !== null && in_array($result->allowed ?? false, [true, 1, '1', 't'], true);
    }
}
