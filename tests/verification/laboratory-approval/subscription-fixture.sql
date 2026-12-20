-- Only installed by the verified disposable driver. No production grant bundle.
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Subscription fixture requires the disposable database owner';
    END IF;
END $$;

CREATE FUNCTION lab_registration.subscription_now() RETURNS timestamptz
LANGUAGE sql VOLATILE SET search_path = pg_catalog AS $$ SELECT clock_timestamp() $$;
REVOKE ALL ON FUNCTION lab_registration.subscription_now() FROM PUBLIC;

-- Internal projection, never granted to the web role. A missing or stale
-- activation produces no entitlement. The receipt's original tier never changes.
CREATE FUNCTION lab_registration.subscription_state(lab char(26))
RETURNS TABLE (revision integer, period text, ends_at timestamptz, state text)
LANGUAGE sql VOLATILE SET search_path = pg_catalog AS $$
    WITH instant AS MATERIALIZED (SELECT lab_registration.subscription_now() AS stamp),
    latest AS (
        SELECT COALESCE(h.revision,1) AS revision, COALESCE(h.term,r.term) AS period,
            r.started_at, COALESCE(h.ends_at,lab_registration.term_end(r.started_at,r.term)) AS ends_at
        FROM lab_registration.manager_activation_receipts r
        JOIN lab_registration.current_reviewed_approvals a
            ON a.application_id = r.application_id AND a.approval_revision = r.approval_revision
            AND r.tier = a.tier AND r.term = a.term
        LEFT JOIN LATERAL (
            SELECT x.revision, x.term, x.ends_at FROM lab_registration.laboratory_renewals x
            WHERE x.application_id = r.application_id ORDER BY x.revision DESC LIMIT 1
        ) h ON true
        WHERE r.organization_id = lab
    )
    SELECT l.revision, l.period, l.ends_at,
        CASE WHEN i.stamp < l.started_at THEN 'unavailable'
             WHEN i.stamp >= l.ends_at THEN 'expired'
             WHEN l.ends_at <= i.stamp + interval '168 hours' THEN 'soon' ELSE 'active' END
    FROM latest l CROSS JOIN instant i
$$;
REVOKE ALL ON FUNCTION lab_registration.subscription_state(char) FROM PUBLIC;

-- OrganizationPermissionGate / invitation issuer is checked by the caller.
-- Only return a decision for an active member in the already bound scope.
CREATE FUNCTION laboratory_workspace.term_for_member(actor text)
RETURNS TABLE (available boolean, ends bigint, tier text, warning boolean)
LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS $$
    SELECT s.state IN ('active','soon'), floor(extract(epoch FROM s.ends_at))::bigint, r.tier, s.state = 'soon'
    FROM lab_registration.manager_activation_receipts r
    JOIN public.organization_memberships m ON m.organization_id = r.organization_id
    CROSS JOIN LATERAL lab_registration.subscription_state(r.organization_id) s
    WHERE current_database() = 'li_browser_pilot_test' AND current_user = 'fixture_admin'
        AND r.organization_id = current_setting('li.organization_id',true)::char(26)
        AND r.organization_id::text = current_setting('li.organization_id',true)
        AND m.user_id = actor::char(26) AND m.user_id::text = actor AND m.status = 'active'
$$;
REVOKE ALL ON FUNCTION laboratory_workspace.term_for_member(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION laboratory_workspace.term_for_member(text) TO li_app;

CREATE FUNCTION laboratory_workspace.choices(actor text, version bigint, epoch bigint, cursor_id text)
RETURNS TABLE (organization_id text, display_name text, state text)
LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS $$
    SELECT d.organization_id, d.display_name, COALESCE(s.state,'unavailable')
    FROM laboratory_workspace.list_for_actor(actor,version,epoch,cursor_id) d
    LEFT JOIN LATERAL lab_registration.subscription_state(d.organization_id::char(26)) s ON true
    WHERE current_database() = 'li_browser_pilot_test' AND current_user = 'fixture_admin'
$$;
REVOKE ALL ON FUNCTION laboratory_workspace.choices(text,bigint,bigint,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION laboratory_workspace.choices(text,bigint,bigint,text) TO li_app;

CREATE FUNCTION lab_registration.renew_laboratory(
    actor text, actor_version bigint, login_epoch bigint, target text, expected integer,
    period text, request_key uuid, audit_key text
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    receipt lab_registration.manager_activation_receipts%ROWTYPE;
    prior lab_registration.laboratory_renewals%ROWTYPE;
    current_term record;
    stamped timestamptz;
    begins timestamptz;
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin'
       OR current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Renewal unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor,actor_version,login_epoch);
    IF expected IS NULL OR expected NOT BETWEEN 1 AND 2147483646 OR request_key IS NULL
       OR period IS NULL OR period NOT IN ('monthly','yearly') THEN RETURN false; END IF;
    PERFORM pg_advisory_xact_lock(hashtextextended(actor || ':renew:' || request_key::text,0));
    PERFORM 1 FROM lab_registration.approval_cases c WHERE c.application_id = target FOR UPDATE;
    IF NOT FOUND THEN RETURN false; END IF;
    SELECT r.* INTO receipt FROM lab_registration.manager_activation_receipts r
        WHERE r.application_id = target;
    IF NOT FOUND THEN RETURN false; END IF;

    -- Serialize with staff changes. Never restore a disabled user, module or tenant.
    PERFORM 1 FROM public.users u WHERE u.id = receipt.manager_id AND u.status = 'active' FOR SHARE;
    IF NOT FOUND THEN RETURN false; END IF;
    PERFORM 1 FROM public.organizations o WHERE o.id = receipt.organization_id
        AND o.type = 'laboratory' AND o.status = 'active' FOR UPDATE;
    IF NOT FOUND THEN RETURN false; END IF;
    PERFORM 1 FROM public.organization_modules md
        JOIN public.organization_memberships m ON m.organization_id = md.organization_id
        JOIN public.role_assignments ra ON ra.membership_id = m.id AND ra.organization_id = m.organization_id
        JOIN public.roles ro ON ro.id = ra.role_id AND ro.organization_id = m.organization_id
        WHERE md.organization_id = receipt.organization_id AND md.module_key = 'laboratory' AND md.status = 'enabled'
        AND m.id = receipt.membership_id AND m.user_id = receipt.manager_id AND m.status = 'active'
        AND ro.key = 'organization_admin' AND ra.revoked_at IS NULL
        AND ra.branch_id IS NULL AND ra.module_key = 'laboratory' FOR SHARE;
    IF NOT FOUND THEN RETURN false; END IF;
    SELECT * INTO current_term FROM lab_registration.subscription_state(receipt.organization_id);
    IF NOT FOUND OR current_term.state = 'unavailable' THEN RETURN false; END IF;
    SELECT h.* INTO prior FROM lab_registration.laboratory_renewals h
        WHERE h.reviewer_id = actor::char(26) AND h.request_id = request_key;
    IF FOUND THEN
        RETURN prior.application_id = receipt.application_id AND prior.revision = expected + 1 AND prior.term = period;
    END IF;
    IF current_term.revision <> expected THEN RETURN false; END IF;
    stamped := lab_registration.subscription_now();
    begins := greatest(stamped,current_term.ends_at);
    INSERT INTO lab_registration.laboratory_renewals
        (application_id,revision,reviewer_id,request_id,term,recorded_at,starts_at,ends_at)
        VALUES (receipt.application_id,expected+1,actor::char(26),request_key,period,stamped,begins,
            lab_registration.term_end(begins,period));
    INSERT INTO public.audit_events(id,actor_id,organization_id,event,target_id)
        VALUES (audit_key::lab_registration.ref,actor::char(26),receipt.organization_id,
            'registration.subscription.renewed',receipt.application_id);
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION lab_registration.renew_laboratory(text,bigint,bigint,text,integer,text,uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION lab_registration.renew_laboratory(text,bigint,bigint,text,integer,text,uuid,text) TO li_app;
COMMIT;
