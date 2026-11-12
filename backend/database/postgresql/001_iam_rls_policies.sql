-- PostgreSQL IAM RLS foundation. Apply ONLY after the IAM Laravel migration creates tables.
-- Execute with trusted migration owner, never with the web application runtime role.
-- Application must execute each tenant operation inside a transaction with SET LOCAL
-- li.organization_id derived from authenticated, authorized server-side membership.
-- IMPORTANT: custom PostgreSQL settings can be SET by a connected client; RLS is
-- defense in depth, NOT an authentication boundary against SQL injection.
\set ON_ERROR_STOP on
BEGIN;
DO $$
DECLARE tbl text;
BEGIN
  FOREACH tbl IN ARRAY ARRAY[
    'organization_memberships','organization_modules','branches',
    'membership_branch_access','role_assignments','organization_invitations'
  ] LOOP
    EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', tbl);
    EXECUTE format('ALTER TABLE public.%I FORCE ROW LEVEL SECURITY', tbl);
    EXECUTE format('DROP POLICY IF EXISTS li_tenant_policy ON public.%I', tbl);
    EXECUTE format(
      'CREATE POLICY li_tenant_policy ON public.%I USING (organization_id = NULLIF(current_setting(''li.organization_id'', true), '''')::char(26)) WITH CHECK (organization_id = NULLIF(current_setting(''li.organization_id'', true), '''')::char(26))',
      tbl
    );
  END LOOP;
END $$;
COMMIT;
