<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE SCHEMA laboratory_workspace;
REVOKE ALL ON SCHEMA laboratory_workspace FROM PUBLIC;

-- Application session/MFA are verified by the caller. This staged function
-- independently fences stale identity/realm and projects only accessible labs.
-- No runtime grant or base RLS change is made by this migration.
CREATE FUNCTION laboratory_workspace.list_for_actor(
    actor_id text, actor_version bigint, login_epoch bigint, after_id text
) RETURNS TABLE (organization_id text, display_name text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
    IF actor_id IS NULL OR actor_id !~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'
        OR (after_id IS NOT NULL AND after_id !~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$')
        OR pg_catalog.row_security_active('public.organization_memberships'::regclass)
        OR pg_catalog.row_security_active('public.organizations'::regclass)
        OR pg_catalog.row_security_active('public.organization_modules'::regclass)
        OR pg_catalog.row_security_active('public.role_assignments'::regclass)
        OR pg_catalog.row_security_active('public.roles'::regclass)
        OR pg_catalog.row_security_active('public.role_permissions'::regclass)
    THEN
        RAISE EXCEPTION 'Laboratory directory unavailable' USING ERRCODE = '42501';
    END IF;

    PERFORM 1 FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' AND s.epoch = login_epoch FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Laboratory directory unavailable' USING ERRCODE = '42501';
    END IF;

    PERFORM 1 FROM public.users u WHERE u.id = actor_id::char(26) AND u.id::text = actor_id
        AND u.status = 'active' AND u.security_version = actor_version
        AND u.email_verified_at IS NOT NULL AND u.mfa_confirmed_at IS NOT NULL AND u.mfa_secret IS NOT NULL
        AND NOT EXISTS (
            SELECT 1 FROM public.platform_role_assignments pr
            WHERE pr.user_id = u.id AND pr.role_key = 'super_admin'
        ) FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Laboratory directory unavailable' USING ERRCODE = '42501';
    END IF;

    RETURN QUERY
        SELECT o.id::text, o.display_name::text
        FROM public.organization_memberships m
        JOIN public.organizations o ON o.id = m.organization_id
        WHERE m.user_id = actor_id::char(26) AND m.status = 'active'
            AND o.type = 'laboratory' AND o.status = 'active'
            AND (after_id IS NULL OR m.organization_id > after_id::char(26))
            AND EXISTS (
                SELECT 1 FROM public.organization_modules om
                WHERE om.organization_id = m.organization_id
                    AND om.module_key = 'laboratory' AND om.status = 'enabled'
            )
            AND EXISTS (
                SELECT 1 FROM public.role_assignments ra
                JOIN public.roles r ON r.organization_id = ra.organization_id AND r.id = ra.role_id
                JOIN public.role_permissions rp ON rp.role_id = r.id
                JOIN public.permissions p ON p.key = rp.permission_key
                WHERE ra.organization_id = m.organization_id AND ra.membership_id = m.id
                    AND ra.revoked_at IS NULL AND ra.branch_id IS NULL
                    AND (ra.module_key IS NULL OR ra.module_key = 'laboratory')
                    AND p.key = 'organization.read'
            )
        ORDER BY m.organization_id
        LIMIT 26;
END;
$$;
REVOKE ALL ON FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text);
DROP SCHEMA laboratory_workspace;
SQL);
    }
};
