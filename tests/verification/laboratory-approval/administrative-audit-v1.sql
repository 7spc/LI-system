-- Disposable opt-in only. The deployment grants do not include this reader.
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Administrative audit requires the disposable browser database';
    END IF;
    CREATE ROLE li_audit_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS NOINHERIT;
END $$;

-- Immutable decisions previously lived only in the registration ledger.
-- Mirror their operation reference in the same commit, without free text.
CREATE FUNCTION platform_audit.record_decision() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
BEGIN
    INSERT INTO public.audit_events (id,actor_id,event,target_id,created_at)
    VALUES (NEW.operation_id,lower(NEW.reviewer_id), 'registration.application.' || NEW.event,
        NEW.application_id,NEW.decided_at);
    RETURN NEW;
END;
$$;
REVOKE ALL ON FUNCTION platform_audit.record_decision() FROM PUBLIC;
CREATE TRIGGER fixture_decision_event AFTER INSERT ON lab_registration.approval_decisions
    FOR EACH ROW EXECUTE FUNCTION platform_audit.record_decision();

CREATE FUNCTION platform_audit.family(kind text) RETURNS text
LANGUAGE sql IMMUTABLE STRICT SET search_path = pg_catalog AS $$
    SELECT CASE
        WHEN kind IN ('registration.review_queue.viewed','registration.approval_candidate.viewed',
            'registration.evidence.attested','registration.application.approved','registration.application.invalidated',
            'registration.application.rejected','registration.manager_setup.activated',
            'registration.manager_setup.existing_activated') THEN 'registration'
        WHEN kind IN ('invitation.created','invitation.renewed','invitation.accepted','laboratory.invitation.cancelled',
            'laboratory.staff.pause','laboratory.staff.resume','laboratory.staff.reports',
            'laboratory.deputy.granted','laboratory.deputy.removed','laboratory.team.granted','laboratory.team.removed',
            'laboratory.invitations.granted','laboratory.invitations.removed') THEN 'team'
        WHEN kind = 'registration.subscription.renewed' THEN 'subscription'
        WHEN kind IN ('laboratory.team.write_denied','laboratory.team.read_denied',
            'registration.subscription.conflict','registration.subscription.denied',
            'platform.audit.denied','platform.audit.invalid') THEN 'denied'
        WHEN kind IN ('platform.geography.viewed','platform.audit.viewed','laboratory.roster.viewed','laboratory.directory.viewed','laboratory.access.viewed') THEN 'access'
    END
$$;
REVOKE ALL ON FUNCTION platform_audit.family(text) FROM PUBLIC;
-- Index maintenance on the append path is required for existing writers too.
GRANT USAGE ON SCHEMA platform_audit TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION platform_audit.family(text) TO li_app, li_setup_fixture;

CREATE INDEX fixture_audit_recent ON public.audit_events (created_at DESC, id DESC)
    WHERE platform_audit.family(event) IS NOT NULL;
CREATE INDEX fixture_audit_family ON public.audit_events (platform_audit.family(event),created_at DESC,id DESC)
    WHERE platform_audit.family(event) IS NOT NULL;
CREATE INDEX fixture_audit_lab ON public.audit_events (organization_id,created_at DESC,id DESC)
    WHERE platform_audit.family(event) IS NOT NULL;

-- A scope-specific, non-secret display alias for synthetic ULIDs. Never an
-- authorization key. Raw person, membership and organization IDs stay in SQL.
CREATE FUNCTION platform_audit.alias_for(kind text, scope text, subject text) RETURNS text
LANGUAGE sql IMMUTABLE STRICT SET search_path = pg_catalog AS $$
    SELECT upper(substr(encode(sha256(convert_to(kind || '/' || scope || '/' || subject,'UTF8')),'hex'),1,12))
$$;
REVOKE ALL ON FUNCTION platform_audit.alias_for(text,text,text) FROM PUBLIC;

CREATE VIEW platform_audit.safe_events WITH (security_barrier=true) AS
    SELECT h.created_at AS stamp,h.id AS position_id,h.event::text AS action,
        platform_audit.family(h.event) AS family,
        coalesce(r.application_id,prior.application_id)::text AS laboratory,
        platform_audit.alias_for('actor',coalesce(h.organization_id::text,prior.organization_id::text,'platform'),h.actor_id::text) AS operator_ref,
        platform_audit.alias_for('target',coalesce(h.organization_id::text,prior.organization_id::text,'platform'),h.target_id::text) AS target_ref,
        platform_audit.alias_for('event','platform',h.id::text) AS event_ref
    FROM public.audit_events h
    LEFT JOIN lab_registration.manager_activation_receipts r ON r.organization_id=h.organization_id
    LEFT JOIN lab_registration.manager_activation_receipts prior ON h.organization_id IS NULL
        AND h.event IN ('registration.application.approved','registration.application.invalidated',
            'registration.evidence.attested','platform.audit.viewed') AND prior.application_id=h.target_id
    WHERE platform_audit.family(h.event) IS NOT NULL AND h.created_at IS NOT NULL;
REVOKE ALL ON platform_audit.safe_events FROM PUBLIC;

-- Follow the established mode -> user -> role lock order and then lock
-- the independent grant. No grants on the underlying identity tables.
CREATE FUNCTION platform_audit.require_reader(actor text, actor_version bigint, login_epoch bigint)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Audit unavailable' USING ERRCODE='42501';
    END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor,actor_version,login_epoch);
    PERFORM 1 FROM platform_audit.reader_grants g
        WHERE g.actor_id=actor::char(26) AND g.actor_version=require_reader.actor_version
          AND g.login_epoch=require_reader.login_epoch AND g.revoked_at IS NULL
          AND g.granted_at <= clock_timestamp() FOR SHARE;
    IF NOT FOUND THEN RAISE EXCEPTION 'Audit unavailable' USING ERRCODE='42501'; END IF;
END;
$$;
REVOKE ALL ON FUNCTION platform_audit.require_reader(text,bigint,bigint) FROM PUBLIC;

GRANT USAGE, CREATE ON SCHEMA platform_audit TO li_audit_fixture;
GRANT USAGE ON SCHEMA public TO li_audit_fixture;
GRANT SELECT ON platform_audit.safe_events TO li_audit_fixture;
GRANT EXECUTE ON FUNCTION platform_audit.require_reader(text,bigint,bigint),
    platform_audit.family(text), platform_audit.alias_for(text,text,text) TO li_audit_fixture;
GRANT INSERT (id,actor_id,event,target_id) ON public.audit_events TO li_audit_fixture;

CREATE FUNCTION platform_audit.read_page(actor text, actor_version bigint, login_epoch bigint,
    requested_family text, requested_lab text, days integer, ceiling timestamptz, before_at timestamptz, before_id text, audit_id text)
RETURNS TABLE(stamp timestamptz, position_id text, action text, family text, laboratory text,
    operator_ref text, target_ref text, event_ref text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    floor_at timestamptz;
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'li_audit_fixture'
        OR current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Audit unavailable' USING ERRCODE='42501';
    END IF;
    PERFORM platform_audit.require_reader(actor,actor_version,login_epoch);
    IF ceiling IS NULL OR ceiling < statement_timestamp() - interval '6 minutes' OR days IS NULL OR days NOT IN (1,7,30)
       OR requested_family IS NULL OR requested_family NOT IN ('all','registration','team','subscription','access','denied')
       OR (requested_lab IS NOT NULL AND requested_lab !~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$')
       OR (before_at IS NULL) <> (before_id IS NULL)
       OR (before_id IS NOT NULL AND before_id !~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$')
       OR audit_id IS NULL OR audit_id !~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'
    THEN RAISE EXCEPTION 'Invalid query' USING ERRCODE='22023'; END IF;
    floor_at := ((least(ceiling,statement_timestamp()) AT TIME ZONE 'Asia/Baghdad')::date - (days-1))::timestamp AT TIME ZONE 'Asia/Baghdad';
    RETURN QUERY SELECT h.stamp,h.position_id::text,h.action,h.family,h.laboratory,
            h.operator_ref,h.target_ref,h.event_ref
        FROM platform_audit.safe_events h
        WHERE h.stamp >= floor_at AND h.stamp <= least(ceiling,statement_timestamp())
          AND (requested_family='all' OR h.family=requested_family)
          AND (requested_lab IS NULL OR h.laboratory=requested_lab)
          AND (before_at IS NULL OR (h.stamp,h.position_id) < (before_at,before_id::char(26)))
        ORDER BY h.stamp DESC,h.position_id DESC LIMIT 21;
    -- PL/pgSQL buffers RETURN QUERY. No rows are released if this write fails.
    INSERT INTO public.audit_events(id,actor_id,event,target_id)
        VALUES (audit_id::char(26),actor::char(26),'platform.audit.viewed',
            CASE WHEN requested_lab IS NOT NULL THEN requested_lab::char(26) END);
END;
$$;
REVOKE ALL ON FUNCTION platform_audit.read_page(text,bigint,bigint,text,text,integer,timestamptz,timestamptz,text,text) FROM PUBLIC;
ALTER FUNCTION platform_audit.read_page(text,bigint,bigint,text,text,integer,timestamptz,timestamptz,text,text) OWNER TO li_audit_fixture;
REVOKE CREATE ON SCHEMA platform_audit FROM li_audit_fixture;
GRANT USAGE ON SCHEMA platform_audit TO li_app;
GRANT EXECUTE ON FUNCTION platform_audit.read_page(text,bigint,bigint,text,text,integer,timestamptz,timestamptz,text,text) TO li_app;
COMMIT;
