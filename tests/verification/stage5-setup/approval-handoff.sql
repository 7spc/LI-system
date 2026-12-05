\set ON_ERROR_STOP on
CREATE ROLE stage5_review_writer LOGIN NOSUPERUSER NOBYPASSRLS;
GRANT CONNECT ON DATABASE li_test TO stage5_review_writer;
SET ROLE setup_fixture_owner;

-- Local contract only. The actual #61 fixture stays separate and is not an authority for IAM.
INSERT INTO setup_fixture.activation_plan VALUES (7, 'gold', 'monthly'), (8, 'silver', 'yearly');
CREATE TABLE setup_fixture.reviewed_plan (
    application_id text NOT NULL REFERENCES setup_fixture.laravel_lab_case (application_id),
    approval_revision integer NOT NULL,
    plan_revision integer NOT NULL REFERENCES setup_fixture.activation_plan (revision),
    manager_id text NOT NULL,
    first_lab text NOT NULL,
    reviewer_id text NOT NULL CHECK (reviewer_id ~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'),
    approved_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, approval_revision),
    UNIQUE (application_id, approval_revision, reviewer_id, approved_at)
);
CREATE TABLE setup_fixture.reviewed_plan_audit (
    application_id text NOT NULL,
    approval_revision integer NOT NULL,
    reviewer_id text NOT NULL,
    occurred_at timestamptz NOT NULL,
    action text NOT NULL CHECK (action = 'fixture_plan_approved'),
    PRIMARY KEY (application_id, approval_revision),
    FOREIGN KEY (application_id, approval_revision, reviewer_id, occurred_at)
        REFERENCES setup_fixture.reviewed_plan (application_id, approval_revision, reviewer_id, approved_at)
);

-- Only the synthetic reviewer connection can execute this. It publishes no access or clock.
CREATE FUNCTION setup_fixture.record_reviewed_plan(case_id text, selected_plan integer, reviewer text)
RETURNS text LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    a setup_fixture.approval%ROWTYPE;
    lab text;
    earlier setup_fixture.reviewed_plan%ROWTYPE;
    event_time timestamptz;
BEGIN
    SELECT * INTO a FROM setup_fixture.approval s WHERE s.id = case_id FOR UPDATE;
    IF NOT FOUND OR a.held OR NOT a.approved OR NOT a.email_verified OR a.identity_kind <> 'existing'
        OR reviewer IS NULL OR reviewer = a.recipient_ref
        OR reviewer !~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$' THEN RETURN 'denied'; END IF;
    SELECT m.first_lab INTO lab FROM setup_fixture.laravel_lab_case m WHERE m.application_id = a.id FOR UPDATE;
    IF NOT FOUND THEN RETURN 'denied'; END IF;
    SELECT * INTO earlier FROM setup_fixture.reviewed_plan d
     WHERE d.application_id = a.id AND d.approval_revision = a.revision;
    IF FOUND THEN
        IF earlier.plan_revision = selected_plan AND earlier.reviewer_id = reviewer
            AND earlier.manager_id = a.recipient_ref AND earlier.first_lab = lab
            AND EXISTS (SELECT 1 FROM setup_fixture.reviewed_plan_audit l
                WHERE l.application_id = a.id AND l.approval_revision = a.revision) THEN
            RETURN 'unchanged';
        END IF;
        RETURN 'conflict';
    END IF;
    IF selected_plan IS DISTINCT FROM a.plan_revision OR NOT EXISTS (
        SELECT 1 FROM setup_fixture.activation_plan p WHERE p.revision = selected_plan
    ) THEN RETURN 'denied'; END IF;
    event_time := clock_timestamp();
    INSERT INTO setup_fixture.reviewed_plan
        VALUES (a.id, a.revision, selected_plan, a.recipient_ref, lab, reviewer, event_time);
    INSERT INTO setup_fixture.reviewed_plan_audit
        VALUES (a.id, a.revision, reviewer, event_time, 'fixture_plan_approved');
    RETURN 'saved';
END;
$$;

-- The original function signature remains unchanged for the Laravel adapter.
CREATE OR REPLACE FUNCTION setup_fixture.laravel_offer(case_id text, actor_id text)
RETURNS TABLE (first_lab text, revision integer)
LANGUAGE sql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
    SELECT m.first_lab, a.revision
    FROM setup_fixture.approval a
    JOIN setup_fixture.laravel_lab_case m ON m.application_id = a.id
    JOIN setup_fixture.reviewed_plan d ON d.application_id = a.id AND d.approval_revision = a.revision
    JOIN setup_fixture.reviewed_plan_audit l
       ON l.application_id = d.application_id AND l.approval_revision = d.approval_revision
      AND l.reviewer_id = d.reviewer_id AND l.occurred_at = d.approved_at
    WHERE a.id = case_id AND a.recipient_ref = actor_id
      AND a.identity_kind = 'existing' AND a.approved AND a.email_verified AND NOT a.held
      AND d.manager_id = a.recipient_ref AND d.first_lab = m.first_lab AND d.plan_revision = a.plan_revision
    FOR UPDATE OF a, m FOR SHARE OF d, l
$$;

REVOKE ALL ON FUNCTION setup_fixture.record_reviewed_plan(text, integer, text) FROM PUBLIC;
GRANT USAGE ON SCHEMA setup_fixture TO stage5_review_writer;
GRANT EXECUTE ON FUNCTION setup_fixture.record_reviewed_plan(text, integer, text) TO stage5_review_writer;
RESET ROLE;
