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
        SELECT 1 FROM tenant_tables t JOIN pg_catalog.pg_class c ON c.oid = t.rel
        WHERE NOT c.relrowsecurity OR NOT c.relforcerowsecurity
    )
) AS allowed
FROM identity_role r
SQL);

        return $result !== null && $result->allowed === true;
    }
}
