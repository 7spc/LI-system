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
