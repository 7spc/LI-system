BEGIN;
DO $$ BEGIN
 IF current_database()<>'li_browser_pilot_test' OR current_user<>'fixture_admin' THEN
  RAISE EXCEPTION 'Wrong sandbox';
 END IF;
END $$;
CREATE OR REPLACE VIEW lab_registration.registration_places AS
 SELECT g.name_ar AS province,d.name_ar AS district,s.name_ar AS area
 FROM public.governorates g JOIN public.districts d ON d.governorate_id=g.id
 LEFT JOIN public.subdistricts s ON s.district_id=d.id WHERE g.country_id='IQ'
 UNION SELECT g.name_ar,d.name_ar,'مركز '||d.name_ar
 FROM public.governorates g JOIN public.districts d ON d.governorate_id=g.id WHERE g.country_id='IQ'
 UNION SELECT province,district,area FROM lab_registration.census_directory
 WHERE (province,district,area) NOT IN (
    ('بابل','الكفل (النخيلة)','مركز الكفل (النخيلة)'),
    ('كركوك','كركوك','قرة هنجير (الربيع)'),('كركوك','كركوك','الملتقى'),
    ('بابل','المسيب','الإسكندرية'),('البصرة','المدينة','عز الدين سليم'),('ديالى','كفري','جبارة'),('ذي قار','الناصرية','أور'),
    ('ديالى','خانقين','جلولاء'),('ديالى','خانقين','السعدية'),('كربلاء','الهندية','الخيرات')
 );
GRANT SELECT ON lab_registration.registration_places TO li_app;
-- The public directory exposes no applicant, reviewer or tenant identifiers.
CREATE OR REPLACE VIEW lab_registration.place_sources AS
 SELECT p.province,p.district,p.area,
 CASE WHEN s.code='LI-IQ-MAYSAN-TAYEB' OR (p.province='ميسان' AND p.area='الطيب') THEN 'parent_review'
      WHEN count(s.id) OVER (PARTITION BY p.province,p.district,p.area)=1 THEN 'catalog'
      WHEN d.id IS NOT NULL AND p.area='مركز '||p.district THEN 'centre'
      ELSE 'statistical' END AS basis
 FROM lab_registration.registration_places p
 JOIN public.governorates g ON g.country_id='IQ' AND g.name_ar=p.province
 LEFT JOIN public.districts d ON d.governorate_id=g.id AND d.name_ar=p.district
 LEFT JOIN public.subdistricts s ON s.district_id=d.id AND s.name_ar=p.area
 WHERE p.area IS NOT NULL;
GRANT SELECT ON lab_registration.place_sources TO li_app;
CREATE TABLE IF NOT EXISTS lab_registration.monthly_boost (
 application_id lab_registration.ref REFERENCES lab_registration.manager_activation_receipts(application_id),
 month_start date NOT NULL,
 revision integer NOT NULL,
 extra integer NOT NULL CHECK(extra BETWEEN 0 AND 1000000),
 editor text NOT NULL,
 changed_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(application_id,month_start,revision)
);
REVOKE ALL ON lab_registration.monthly_boost FROM PUBLIC,li_app;
CREATE OR REPLACE FUNCTION lab_registration.boosts(actor text,ver bigint,epoch bigint,
 target text,expected integer,amount integer,period date)
RETURNS TABLE(ref text,title text,base integer,extra integer,rev integer,cycle date)
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE stamp date := date_trunc('month',clock_timestamp() AT TIME ZONE 'Asia/Baghdad')::date;
BEGIN
 PERFORM lab_registration.fence_laboratory_reviewer(actor,ver,epoch);
 IF target IS NOT NULL THEN
  LOCK TABLE lab_registration.monthly_boost IN SHARE ROW EXCLUSIVE MODE;
  IF period IS DISTINCT FROM stamp OR expected IS DISTINCT FROM (
   SELECT coalesce(max(b.revision),0) FROM lab_registration.monthly_boost b
    WHERE b.application_id::text=target AND b.month_start=stamp
  ) THEN RETURN; END IF;
  INSERT INTO lab_registration.monthly_boost
  SELECT r.application_id,stamp,expected+1,amount,actor,clock_timestamp()
   FROM lab_registration.manager_activation_receipts r
   JOIN lab_registration.web_intakes w ON w.application_id=r.application_id
   CROSS JOIN LATERAL lab_registration.subscription_state(r.organization_id) s
   WHERE r.application_id::text=target AND s.state IN ('active','soon');
  IF NOT FOUND THEN RETURN; END IF;
 END IF;
 RETURN QUERY SELECT r.application_id::text,w.laboratory_name::text,w.requested_slots::integer,
  coalesce(x.extra,0),coalesce(x.revision,0),stamp
  FROM lab_registration.manager_activation_receipts r
  JOIN lab_registration.web_intakes w ON w.application_id=r.application_id
  CROSS JOIN LATERAL lab_registration.subscription_state(r.organization_id) s
  LEFT JOIN LATERAL (SELECT b.extra,b.revision FROM lab_registration.monthly_boost b
   WHERE b.application_id=r.application_id AND b.month_start=stamp ORDER BY b.revision DESC LIMIT 1) x ON true
  WHERE s.state IN ('active','soon') AND (target IS NULL OR r.application_id::text=target)
  ORDER BY w.laboratory_name;
END $$;
REVOKE ALL ON FUNCTION lab_registration.boosts(text,bigint,bigint,text,integer,integer,date) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION lab_registration.boosts(text,bigint,bigint,text,integer,integer,date) TO li_app;
CREATE OR REPLACE FUNCTION laboratory_workspace.member_plan(actor text)
RETURNS jsonb LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT v.details || jsonb_build_object('slots',(v.details->>'slots')::integer+coalesce(x.extra,0))
 FROM lab_registration.manager_activation_receipts r
 JOIN lab_registration.web_intakes w ON w.application_id=r.application_id
 JOIN lab_registration.plan_versions v ON v.code=w.requested_tier AND v.revision=w.plan_revision
 JOIN public.organization_memberships m ON m.organization_id=r.organization_id
 LEFT JOIN LATERAL (SELECT b.extra FROM lab_registration.monthly_boost b
   WHERE b.application_id=r.application_id
   AND b.month_start=date_trunc('month',clock_timestamp() AT TIME ZONE 'Asia/Baghdad')::date
   AND EXISTS (SELECT 1 FROM lab_registration.subscription_state(r.organization_id) s WHERE s.state IN ('active','soon'))
   ORDER BY b.revision DESC LIMIT 1) x ON true
 WHERE r.organization_id::text=current_setting('li.organization_id',true)
 AND m.user_id::text=actor AND m.status='active' AND current_database()='li_browser_pilot_test'
$$;
CREATE OR REPLACE FUNCTION lab_registration.read_web_dashboard(actor text, version bigint, epoch bigint, audit_id text, after_case text)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    summary jsonb;
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Dashboard unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor, version, epoch);
    INSERT INTO public.audit_events (id, actor_id, event)
        VALUES (audit_id::lab_registration.ref, actor::char(26), 'registration.dashboard.viewed');

    -- Only confirmed, current web submissions. A superseded approval can
    -- never confer the activated state. No email, licence, tenant or user IDs.
    WITH cases AS (
        SELECT w.application_id::text AS id, w.laboratory_name AS name,
            COALESCE(loc.province,g.name_ar) AS province, COALESCE(loc.district,d.name_ar) AS district,
            CASE WHEN a.application_id IS NOT NULL AND r.application_id IS NOT NULL THEN 'active'
                 WHEN a.application_id IS NOT NULL THEN 'approved'
                 WHEN e.duplicate_state = 'held' THEN 'held' ELSE 'review' END AS phase,
            e.evidence_complete AS verified, a.tier, a.term,
            w.requested_tier AS "requestedTier", w.requested_term AS "requestedTerm",
            w.requested_slots AS "requestedSlots",
            floor(extract(epoch FROM w.submitted_at))::bigint AS submitted,
            floor(extract(epoch FROM r.started_at))::bigint AS started,
            CASE WHEN s.revision IS NOT NULL THEN jsonb_build_object(
                'revision',s.revision,'term',s.period,'state',s.state,
                'ends',floor(extract(epoch FROM s.ends_at))::bigint) END AS subscription
        FROM lab_registration.web_intakes w
        LEFT JOIN lab_registration.declared_locations loc ON loc.application_id=w.application_id
        JOIN lab_registration.current_review_evidence e ON e.application_id = w.application_id
        JOIN lab_registration.review_evidence proof
            ON proof.application_id = e.application_id AND proof.revision = e.revision
        JOIN lab_registration.initial_email_challenges ch ON ch.application_id = proof.application_id
            AND ch.challenge_id = proof.email_verification_ref AND ch.confirmed_at IS NOT NULL
        JOIN public.governorates g ON g.id = e.governorate_id
        JOIN public.districts d ON d.id = e.district_id AND d.governorate_id = g.id
        LEFT JOIN lab_registration.current_reviewed_approvals a ON a.application_id = e.application_id
        LEFT JOIN lab_registration.manager_activation_receipts r ON r.application_id = a.application_id
            AND r.approval_revision = a.approval_revision
        LEFT JOIN LATERAL lab_registration.subscription_state(r.organization_id) s ON r.organization_id IS NOT NULL
        WHERE e.state = 'submitted'
        ORDER BY w.submitted_at, w.application_id LIMIT 25
    ), separate AS MATERIALIZED (
        -- A second laboratory can be activated without a web intake. Show
        -- only confirmed activation receipts, outside the web intake metrics.
        SELECT r.application_id::text AS id, o.display_name AS name, r.tier,
            jsonb_build_object('revision',s.revision,'term',s.period,'state',s.state,
                'ends',floor(extract(epoch FROM s.ends_at))::bigint) AS subscription
        FROM lab_registration.manager_activation_receipts r
        JOIN public.organizations o ON o.id = r.organization_id
        CROSS JOIN LATERAL lab_registration.subscription_state(r.organization_id) s
        WHERE (after_case IS NULL OR r.application_id > after_case)
            AND NOT EXISTS (SELECT 1 FROM lab_registration.web_intakes w WHERE w.application_id = r.application_id)
        ORDER BY r.application_id LIMIT 26
    ), history AS (
        SELECT h.event, floor(extract(epoch FROM h.created_at))::bigint AS at
        FROM public.audit_events h
        WHERE h.actor_id = actor::char(26) AND h.event IN (
            'registration.review_queue.viewed','registration.approval_candidate.viewed',
            'registration.evidence.attested','registration.application.rejected','registration.subscription.renewed',
            'identity.password_verified','identity.logout','identity.sessions_revoked'
        )
        ORDER BY h.created_at DESC, h.id DESC LIMIT 15
    )
    SELECT jsonb_build_object(
        'rows', COALESCE((SELECT jsonb_agg(CASE WHEN c.subscription IS NULL THEN to_jsonb(c) - 'subscription'
            ELSE to_jsonb(c) END ORDER BY c.submitted,c.id) FROM cases c), '[]'::jsonb),
        'additional', COALESCE((SELECT jsonb_agg(v ORDER BY v.id)
            FROM (SELECT * FROM separate ORDER BY id LIMIT 25) v), '[]'::jsonb),
        'more', EXISTS (SELECT 1 FROM separate OFFSET 25),
        'events', COALESCE((SELECT jsonb_agg(h ORDER BY h.at DESC) FROM history h), '[]'::jsonb),
        'asOf', floor(extract(epoch FROM statement_timestamp()))::bigint
    ) INTO summary;
    RETURN summary;
END;
$$;
COMMIT;
