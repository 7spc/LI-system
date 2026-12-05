-- Disposable local rehearsal only; not a Laravel migration.
\set ON_ERROR_STOP on
BEGIN;
DO $scope$
BEGIN
    IF current_database() <> 'li_stage4_persistence_test'
        OR current_user <> 'stage4_fixture_owner'
        OR host(inet_server_addr()) IS DISTINCT FROM '127.0.0.1'
        OR current_setting('application_name') <> 'li-stage4-synthetic'
        OR EXISTS (SELECT FROM pg_roles WHERE rolname IN (current_user, 'stage5_fixture_decider')
                  AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb)) THEN
        RAISE EXCEPTION 'Expected discarded synthetic data only';
    END IF;
END
$scope$;
CREATE TABLE stage4_fixture.plan_decisions (
    application_id varchar(26) PRIMARY KEY REFERENCES stage4_fixture.applications (id),
    tier text NOT NULL CHECK (tier IN ('gold', 'silver')),
    revision integer NOT NULL CHECK (revision = 1),
    term text NOT NULL CHECK (term IN ('monthly', 'yearly')),
    state text NOT NULL CHECK (state = 'approved_pending_setup'),
    decided_at timestamptz NOT NULL
);
CREATE TABLE stage4_fixture.plan_decision_audit (
    application_id varchar(26) PRIMARY KEY REFERENCES stage4_fixture.plan_decisions (application_id),
    actor_id varchar(26) NOT NULL CHECK (actor_id ~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'),
    event text NOT NULL CHECK (event = 'registration.synthetic.approved'),
    occurred_at timestamptz NOT NULL
);
CREATE VIEW stage4_fixture.plan_choice WITH (security_barrier = true) AS
SELECT application_id, tier, term, state FROM stage4_fixture.plan_decisions;

-- A dedicated local writer may execute this one operation but can't read
-- the source, alter a saved decision or write an activation. All relations
-- are qualified and the function owner is the disposable non-superuser.
CREATE FUNCTION stage4_fixture.choose_plan(target varchar, actor varchar, selected_tier text, selected_term text)
RETURNS text LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $choose$
DECLARE
    inserted varchar(26);
    existing stage4_fixture.plan_decisions%ROWTYPE;
    ts timestamptz := clock_timestamp();
BEGIN
    IF target IS DISTINCT FROM '01KB0000000000000000000A01'
        OR actor IS NULL OR actor !~* '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'
        OR selected_tier NOT IN ('gold', 'silver') OR selected_tier IS NULL
        OR selected_term NOT IN ('monthly', 'yearly') OR selected_term IS NULL THEN
        RETURN 'invalid';
    END IF;
    INSERT INTO stage4_fixture.plan_decisions (application_id, tier, revision, term, state, decided_at)
    SELECT a.id, selected_tier, 1, selected_term, 'approved_pending_setup', ts
    FROM stage4_fixture.applications a WHERE a.id = target AND a.verified_at IS NOT NULL
    ON CONFLICT (application_id) DO NOTHING RETURNING application_id INTO inserted;
    IF inserted IS NOT NULL THEN
        INSERT INTO stage4_fixture.plan_decision_audit (application_id, actor_id, event, occurred_at)
        VALUES (inserted, actor, 'registration.synthetic.approved', ts);
        RETURN 'saved';
    END IF;
    SELECT * INTO existing FROM stage4_fixture.plan_decisions WHERE application_id = target;
    IF NOT FOUND THEN RETURN 'missing'; END IF;
    IF existing.tier = selected_tier AND existing.term = selected_term THEN RETURN 'unchanged'; END IF;
    RETURN 'conflict';
END
$choose$;
REVOKE ALL ON FUNCTION stage4_fixture.choose_plan(varchar, varchar, text, text) FROM PUBLIC;
GRANT USAGE ON SCHEMA stage4_fixture TO stage5_fixture_decider;
GRANT SELECT ON stage4_fixture.plan_choice TO stage4_fixture_reader;
GRANT EXECUTE ON FUNCTION stage4_fixture.choose_plan(varchar, varchar, text, text) TO stage5_fixture_decider;
COMMIT;
