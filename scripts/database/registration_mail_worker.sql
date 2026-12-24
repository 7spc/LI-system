-- Separate reviewed deployment only. Never included by the Docker launcher.
BEGIN;
DO $$
BEGIN
 IF current_database()='li_browser_pilot_test' OR NOT EXISTS (
     SELECT FROM pg_roles WHERE rolname='li_notice_worker' AND NOT rolsuper
     AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolbypassrls AND NOT rolreplication
 ) OR pg_has_role('li_notice_worker','li_app','MEMBER')
   OR pg_has_role('li_app','li_notice_worker','MEMBER')
   OR has_table_privilege('li_notice_worker','lab_registration.initial_email_recipients','SELECT')
   OR has_table_privilege('li_notice_worker','lab_registration.web_intakes','SELECT') THEN
    RAISE EXCEPTION 'Mail worker must be a dedicated restricted role outside the pilot';
 END IF;
END $$;
GRANT USAGE ON SCHEMA lab_registration TO li_notice_worker;
REVOKE ALL ON FUNCTION lab_registration.claim_notice(text),lab_registration.finish_notice(text,text,boolean) FROM li_app;
GRANT EXECUTE ON FUNCTION lab_registration.claim_notice(text),lab_registration.finish_notice(text,text,boolean) TO li_notice_worker;
COMMIT;
