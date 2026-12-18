DO $$
BEGIN
    IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Browser fixture grants require a disposable owner and database';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'li_setup_fixture') THEN
        CREATE ROLE li_setup_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'li_confirmation_fixture') THEN
        CREATE ROLE li_confirmation_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
    END IF;
END $$;
-- Independently selectable, non-clinical summaries in this disposable catalog only.
INSERT INTO public.permissions (key) VALUES ('laboratory.team.summary'), ('laboratory.invitations.summary')
    ON CONFLICT (key) DO NOTHING;
GRANT USAGE ON SCHEMA lab_registration TO li_app;
GRANT EXECUTE ON FUNCTION
    lab_registration.read_review_queue(text, bigint, bigint, text, text),
    lab_registration.read_laboratory_approval(text, bigint, bigint, text, text),
    lab_registration.approve_laboratory_application(text, bigint, bigint, text, bigint, text, text, text),
    lab_registration.attest_laboratory_evidence(text, bigint, bigint, text, bigint, text, text, text, text, text, text, text)
TO li_app;

GRANT USAGE ON SCHEMA public, lab_registration TO li_setup_fixture;
GRANT SELECT (id, mode, epoch), UPDATE (id) ON public.web_login_mode_state TO li_setup_fixture;
GRANT SELECT (application_id, existing_manager_id), UPDATE (application_id)
    ON lab_registration.approval_cases TO li_setup_fixture;
GRANT SELECT ON lab_registration.manager_setup_tickets, lab_registration.current_reviewed_approvals,
    lab_registration.licence_review_claims, lab_registration.review_evidence,
    lab_registration.initial_email_challenges TO li_setup_fixture;
GRANT INSERT, SELECT (application_id, approval_revision)
    ON lab_registration.new_manager_setup_receipts TO li_setup_fixture;
GRANT INSERT (id, event, target_id) ON public.audit_events TO li_setup_fixture;

GRANT SELECT ON lab_registration.new_manager_setup_receipts TO li_setup_fixture;
GRANT INSERT, SELECT (application_id, approval_revision)
    ON lab_registration.new_manager_enrollment_drafts TO li_setup_fixture;

GRANT SELECT (first_organization_id, target_organization_id)
    ON lab_registration.approval_cases TO li_setup_fixture;
GRANT SELECT ON lab_registration.approval_decisions, lab_registration.initial_email_recipients,
    lab_registration.new_manager_enrollment_drafts TO li_setup_fixture;
GRANT SELECT (application_id), INSERT ON lab_registration.manager_activation_receipts TO li_setup_fixture;
GRANT SELECT ON organizations, organization_memberships, role_assignments, roles, organization_modules TO li_setup_fixture;
GRANT SELECT (id, status, password, mfa_secret, mfa_confirmed_at, email_verified_at, mfa_last_step) ON users TO li_setup_fixture;
GRANT INSERT (actor_id, organization_id) ON audit_events TO li_setup_fixture;

GRANT USAGE ON SCHEMA lab_registration TO li_confirmation_fixture;
GRANT SELECT (application_id), UPDATE (application_id)
    ON lab_registration.approval_cases TO li_confirmation_fixture;
GRANT SELECT, UPDATE (confirmed_at, digest)
    ON lab_registration.initial_email_challenges TO li_confirmation_fixture;
GRANT SELECT, INSERT ON lab_registration.review_evidence TO li_confirmation_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    OWNER TO li_confirmation_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    SECURITY DEFINER;
GRANT EXECUTE ON FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    TO li_app;
ALTER FUNCTION lab_registration.redeem_new_manager_setup_ticket(lab_registration.ref, lab_registration.ref, text, text, lab_registration.ref) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.redeem_new_manager_setup_ticket(lab_registration.ref, lab_registration.ref, text, text, lab_registration.ref) TO li_app;
ALTER FUNCTION lab_registration.check_or_stage_new_manager_enrollment(text, text, text, bigint, lab_registration.ref) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.check_or_stage_new_manager_enrollment(text, text, text, bigint, lab_registration.ref) TO li_app;
ALTER FUNCTION lab_registration.lock_new_manager_activation(text) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.lock_new_manager_activation(text) TO li_app;
ALTER FUNCTION lab_registration.record_new_manager_activation(text, text, text, bigint, lab_registration.ref) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.record_new_manager_activation(text, text, text, bigint, lab_registration.ref) TO li_app;
GRANT SELECT (user_id, role_key) ON platform_role_assignments TO li_setup_fixture;
ALTER FUNCTION lab_registration.lock_existing_manager_activation(text, text, bigint) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.lock_existing_manager_activation(text, text, bigint) TO li_app;
ALTER FUNCTION lab_registration.record_existing_manager_activation(text, text, bigint, text, bigint, lab_registration.ref) OWNER TO li_setup_fixture;
GRANT EXECUTE ON FUNCTION lab_registration.record_existing_manager_activation(text, text, bigint, text, bigint, lab_registration.ref) TO li_app;

-- Only this disposable DB has the web intake and personal chooser capabilities.
GRANT INSERT (request_id, laboratory_name, email_tag, sealed_contact)
    ON lab_registration.web_intakes TO li_app;
GRANT EXECUTE ON FUNCTION lab_registration.web_review(text, bigint, bigint, text, text),
    lab_registration.reject_application(text, bigint, bigint, text, bigint, text, text) TO li_app;
GRANT USAGE ON SCHEMA laboratory_workspace TO li_app;
GRANT EXECUTE ON FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text) TO li_app;

-- The ephemeral mail viewer can hold 25 distinct applications per run.
-- Apply this only to actual inserts, so duplicate retries still work at capacity.
CREATE FUNCTION lab_registration.check_fixture_capacity() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('li.fixture.web_intakes'), 25);
    IF EXISTS (SELECT 1 FROM lab_registration.web_intakes LIMIT 1 OFFSET 25) THEN
        RAISE EXCEPTION 'Fixture inbox capacity reached' USING ERRCODE = 'P2501';
    END IF;
    RETURN NEW;
END;
$$;
REVOKE ALL ON FUNCTION lab_registration.check_fixture_capacity() FROM PUBLIC;
CREATE TRIGGER fixture_intake_capacity AFTER INSERT ON lab_registration.web_intakes
    FOR EACH ROW EXECUTE FUNCTION lab_registration.check_fixture_capacity();

-- Disposable only, just like the bounded web intake. No dashboard routine
-- or privilege is installed by migrations or the deployment grant bundle.
BEGIN;
CREATE INDEX fixture_dashboard_actor_recent ON public.audit_events
    (actor_id, created_at DESC, id DESC) WHERE event IN (
        'registration.review_queue.viewed','registration.approval_candidate.viewed',
        'registration.evidence.attested','registration.application.rejected',
        'identity.password_verified','identity.logout','identity.sessions_revoked'
    );
CREATE FUNCTION lab_registration.read_web_dashboard(actor text, version bigint, epoch bigint, audit_id text)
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
            g.name_ar AS province, d.name_ar AS district,
            CASE WHEN a.application_id IS NOT NULL AND r.application_id IS NOT NULL THEN 'active'
                 WHEN a.application_id IS NOT NULL THEN 'approved'
                 WHEN e.duplicate_state = 'held' THEN 'held' ELSE 'review' END AS phase,
            e.evidence_complete AS verified, a.tier, a.term,
            floor(extract(epoch FROM w.submitted_at))::bigint AS submitted,
            floor(extract(epoch FROM r.started_at))::bigint AS started
        FROM lab_registration.web_intakes w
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
        WHERE e.state = 'submitted'
        ORDER BY w.submitted_at, w.application_id LIMIT 25
    ), history AS (
        SELECT h.event, floor(extract(epoch FROM h.created_at))::bigint AS at
        FROM public.audit_events h
        WHERE h.actor_id = actor::char(26) AND h.event IN (
            'registration.review_queue.viewed','registration.approval_candidate.viewed',
            'registration.evidence.attested','registration.application.rejected',
            'identity.password_verified','identity.logout','identity.sessions_revoked'
        )
        ORDER BY h.created_at DESC, h.id DESC LIMIT 15
    )
    SELECT jsonb_build_object(
        'rows', COALESCE((SELECT jsonb_agg(c ORDER BY c.submitted,c.id) FROM cases c), '[]'::jsonb),
        'events', COALESCE((SELECT jsonb_agg(h ORDER BY h.at DESC) FROM history h), '[]'::jsonb),
        'asOf', floor(extract(epoch FROM statement_timestamp()))::bigint
    ) INTO summary;
    RETURN summary;
END;
$$;
REVOKE ALL ON FUNCTION lab_registration.read_web_dashboard(text,bigint,bigint,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION lab_registration.read_web_dashboard(text,bigint,bigint,text) TO li_app;
COMMIT;
