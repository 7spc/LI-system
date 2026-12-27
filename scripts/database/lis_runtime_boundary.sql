-- Local startup guard. Run with the runtime connection after LIS migrations.
DO $guard$
DECLARE
    rel text;
    target oid;
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'li_app'
       OR session_user <> current_user OR current_setting('row_security') <> 'on'
       OR EXISTS (SELECT FROM pg_roles WHERE rolname=current_user
                   AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication))
       OR pg_has_role(current_user,'fixture_admin','MEMBER')
       OR has_schema_privilege(current_user,'laboratory_workspace','CREATE') THEN
        RAISE EXCEPTION 'LIS runtime role is outside the local boundary';
    END IF;
    FOREACH rel IN ARRAY ARRAY[
        'demo_entries','demo_prices','demo_orders','demo_steps','demo_roles','demo_labels',
        'patient_registry','intakes','intake_events','sections','routing','result_versions',
        'report_styles','issued_reports','operations','app_accounts','openings','bookings',
        'mobile_profile','pins','quality_events','document_events','hr_events','task_events'
    ] LOOP
        SELECT c.oid INTO target FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
        WHERE n.nspname='laboratory_workspace' AND c.relname=rel AND c.relkind='r'
          AND c.relrowsecurity AND c.relforcerowsecurity
          AND NOT pg_has_role(c.relowner,'MEMBER');
        IF target IS NULL OR NOT row_security_active(target)
           OR NOT has_table_privilege(current_user,target,'SELECT')
           OR has_table_privilege(current_user,target,'TRUNCATE')
           OR NOT EXISTS (SELECT FROM pg_policy WHERE polrelid=target AND polcmd IN ('*','r')
                          AND polqual IS NOT NULL AND polpermissive
                          AND (SELECT oid FROM pg_roles WHERE rolname=current_user)=ANY(polroles)) THEN
            RAISE EXCEPTION 'Missing or unsafe LIS table boundary on %',rel;
        END IF;
        IF rel NOT IN ('mobile_profile','pins') AND has_table_privilege(current_user,target,'DELETE') THEN
            RAISE EXCEPTION 'Unexpected DELETE on %',rel;
        END IF;
        IF rel NOT IN ('mobile_profile','pins','bookings','openings')
           AND has_any_column_privilege(current_user,target,'UPDATE') THEN
            RAISE EXCEPTION 'Unexpected UPDATE on %',rel;
        END IF;
    END LOOP;
END $guard$;
