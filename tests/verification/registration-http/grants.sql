-- For the freshly created local li_test database only. Never apply to production.
BEGIN;
DO $fixture$
BEGIN
    IF current_database() <> 'li_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Registration HTTP rehearsal requires its disposable DB';
    END IF;
END
$fixture$;
CREATE ROLE li_registration_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
GRANT USAGE ON SCHEMA lab_registration TO li_registration_fixture, li_app;
GRANT SELECT (application_id), UPDATE (application_id)
    ON lab_registration.approval_cases TO li_registration_fixture;
GRANT SELECT, UPDATE (confirmed_at, digest)
    ON lab_registration.initial_email_challenges TO li_registration_fixture;
GRANT SELECT, INSERT
    ON lab_registration.review_evidence TO li_registration_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    OWNER TO li_registration_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    SECURITY DEFINER;
GRANT EXECUTE ON FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    TO li_app;
COMMIT;
