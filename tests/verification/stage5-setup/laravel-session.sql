\set ON_ERROR_STOP on
GRANT CONNECT ON DATABASE li_test TO li_app;
SET ROLE setup_fixture_owner;
CREATE TABLE setup_fixture.laravel_lab_case (
    application_id text PRIMARY KEY REFERENCES setup_fixture.approval (id),
    first_lab text NOT NULL,
    CHECK (first_lab ~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$')
);
CREATE TABLE setup_fixture.laravel_receipt (
    application_id text PRIMARY KEY REFERENCES setup_fixture.approval (id),
    revision integer NOT NULL,
    actor_id text NOT NULL,
    session_stamp text NOT NULL CHECK (session_stamp ~ '^[0-9a-f]{64}$')
);

CREATE FUNCTION setup_fixture.laravel_offer(case_id text, actor_id text)
RETURNS TABLE (first_lab text, revision integer)
LANGUAGE sql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
    SELECT m.first_lab, a.revision
    FROM setup_fixture.approval a JOIN setup_fixture.laravel_lab_case m ON m.application_id = a.id
    WHERE a.id = case_id AND a.recipient_ref = actor_id
      AND a.identity_kind = 'existing' AND a.approved AND a.email_verified AND NOT a.held
    FOR UPDATE OF a, m
$$;

CREATE FUNCTION setup_fixture.laravel_finish(
    case_id text, actor text, expected_lab text, expected_revision integer, stamp text, verified_here boolean
)
RETURNS TABLE (started_at timestamptz, chosen_plan_revision integer, tier text, period text)
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM setup_fixture.laravel_offer(case_id, actor) o
                   WHERE o.first_lab = expected_lab AND o.revision = expected_revision) THEN RETURN; END IF;
    IF EXISTS (SELECT 1 FROM setup_fixture.laravel_receipt r WHERE r.application_id = case_id) THEN
        RETURN QUERY SELECT s.started_at, s.plan_revision, s.tier, s.period
          FROM setup_fixture.laravel_receipt r
          JOIN setup_fixture.lab_manager m USING (application_id)
          JOIN setup_fixture.subscription_start s USING (application_id)
          JOIN setup_fixture.activation_audit a USING (application_id)
          WHERE r.application_id = case_id AND r.actor_id = actor AND r.session_stamp = stamp
            AND r.revision = expected_revision AND m.approval_revision = r.revision
            AND m.authority = 'existing_manager' AND m.recipient_ref = actor;
        RETURN;
    END IF;
    IF verified_here IS DISTINCT FROM true THEN RETURN; END IF;
    INSERT INTO setup_fixture.laravel_receipt VALUES (case_id, expected_revision, actor, stamp);
    RETURN QUERY SELECT * FROM setup_fixture.commit_lab(case_id, expected_revision, 'existing_manager');
END;
$$;
REVOKE ALL ON FUNCTION setup_fixture.laravel_offer(text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.laravel_finish(text, text, text, integer, text, boolean) FROM PUBLIC;
GRANT USAGE ON SCHEMA setup_fixture TO li_app;
GRANT EXECUTE ON FUNCTION setup_fixture.laravel_offer(text, text) TO li_app;
GRANT EXECUTE ON FUNCTION setup_fixture.laravel_finish(text, text, text, integer, text, boolean) TO li_app;
RESET ROLE;
