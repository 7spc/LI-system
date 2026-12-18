-- Run only inside the fresh owner-controlled Chromium rehearsal.
BEGIN;
DO $$
DECLARE
    plan json;
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Expected the disposable pilot';
    END IF;
    IF has_any_column_privilege('li_app','platform_audit.reader_grants','SELECT,INSERT,UPDATE')
        OR has_table_privilege('li_app','platform_audit.reader_grants','DELETE,TRUNCATE')
        OR has_any_column_privilege('li_app','platform_audit.safe_events','SELECT')
        OR has_any_column_privilege('li_app','public.audit_events','SELECT,UPDATE')
        OR has_table_privilege('li_app','public.audit_events','DELETE,TRUNCATE')
        OR has_schema_privilege('li_app','platform_audit','CREATE')
        OR has_function_privilege('li_app','platform_audit.require_reader(text,bigint,bigint)','EXECUTE')
        OR has_any_column_privilege('li_audit_fixture','public.audit_events','SELECT,UPDATE')
        OR has_any_column_privilege('li_audit_fixture','platform_audit.reader_grants','SELECT,UPDATE')
        OR pg_has_role('li_app','li_audit_fixture','MEMBER') THEN
        RAISE EXCEPTION 'Unexpected audit grants';
    END IF;
    PERFORM set_config('probe.actor',g.actor_id::text,true),
        set_config('probe.version',g.actor_version::text,true),set_config('probe.epoch',g.login_epoch::text,true)
        FROM platform_audit.reader_grants g WHERE g.revoked_at IS NULL;
    IF NOT FOUND THEN RAISE EXCEPTION 'Missing grant'; END IF;

    INSERT INTO public.audit_events(id,event,created_at)
        SELECT lpad(i::text,26,'0'),'laboratory.roster.viewed',statement_timestamp() - (i/10)*interval '1 minute'
        FROM generate_series(1,10000) i;
    INSERT INTO public.audit_events(id,event,created_at) VALUES
        (repeat('0',26),'unlisted.sentinel',statement_timestamp());
    IF EXISTS (SELECT 1 FROM platform_audit.safe_events WHERE action='unlisted.sentinel') THEN
        RAISE EXCEPTION 'Unexpected event in projection';
    END IF;
    ANALYZE public.audit_events;
    EXECUTE $q$EXPLAIN (ANALYZE,BUFFERS,FORMAT JSON)
        SELECT stamp,position_id,action,family,laboratory,operator_ref,target_ref,event_ref
        FROM platform_audit.safe_events
        WHERE stamp >= statement_timestamp() - interval '7 days' AND stamp <= statement_timestamp()
        ORDER BY stamp DESC,position_id DESC LIMIT 21$q$ INTO plan;
    IF plan->0->'Plan'->>'Actual Rows' <> '21' OR plan::text NOT LIKE '%fixture_audit_recent%' THEN
        RAISE EXCEPTION 'Recent page did not use the bounded index';
    END IF;
END $$;
SET LOCAL ROLE li_setup_fixture;
INSERT INTO public.audit_events(id,event) VALUES (repeat('1',26),'unlisted.sentinel');
SET LOCAL ROLE li_app;
INSERT INTO public.audit_events(id,event) VALUES (repeat('2',26),'unlisted.sentinel');
DO $$
DECLARE
    who text := current_setting('probe.actor');
    version bigint := current_setting('probe.version')::bigint;
    epoch bigint := current_setting('probe.epoch')::bigint;
    n integer;
BEGIN
    BEGIN
        PERFORM 1 FROM platform_audit.read_page(who,version+1,epoch,'all',NULL,1,now(),NULL,NULL,repeat('3',26));
        RAISE EXCEPTION 'Wrong version';
    EXCEPTION WHEN insufficient_privilege THEN NULL;
    END;
    BEGIN
        PERFORM 1 FROM platform_audit.read_page(who,version,epoch+1,'all',NULL,1,now(),NULL,NULL,repeat('3',26));
        RAISE EXCEPTION 'Wrong epoch';
    EXCEPTION WHEN insufficient_privilege THEN NULL;
    END;
    BEGIN
        PERFORM 1 FROM platform_audit.read_page(who,version,epoch,'all',NULL,90,now(),NULL,NULL,repeat('3',26));
        RAISE EXCEPTION 'Wrong period';
    EXCEPTION WHEN invalid_parameter_value THEN NULL;
    END;
    SELECT count(*) INTO n FROM platform_audit.read_page(who,version,epoch,'all',NULL,7,statement_timestamp(),NULL,NULL,repeat('3',26));
    IF n <> 21 THEN RAISE EXCEPTION 'Unbounded or incomplete read'; END IF;
    BEGIN
        PERFORM 1 FROM platform_audit.read_page(who,version,epoch,'all',NULL,7,statement_timestamp(),NULL,NULL,repeat('3',26));
        RAISE EXCEPTION 'Returned data despite failed read log';
    EXCEPTION WHEN unique_violation THEN NULL;
    END;
END $$;
RESET ROLE;
DO $$
BEGIN
    IF (SELECT count(*) FROM public.audit_events WHERE event='platform.audit.viewed' AND id=repeat('3',26)) <> 1 THEN
        RAISE EXCEPTION 'Wrong log count';
    END IF;
END $$;
ROLLBACK;
