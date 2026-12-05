-- Local synthetic rehearsal only; not a Laravel migration or authorization service.
\set ON_ERROR_STOP on
BEGIN;
DO $guard$
BEGIN
    IF current_database() <> 'li_stage5_activation_test'
       OR current_user <> 'stage5_fixture_owner'
       OR host(inet_server_addr()) IS DISTINCT FROM '127.0.0.1'
       OR current_setting('application_name') <> 'li-stage5-synthetic'
       OR EXISTS (
            SELECT FROM pg_roles WHERE rolname IN (current_user, 'stage5_fixture_runner')
            AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb)
       ) THEN
        RAISE EXCEPTION 'Expected a dedicated disposable loopback database';
    END IF;
END
$guard$;

CREATE SCHEMA stage5_fixture;
REVOKE ALL ON SCHEMA stage5_fixture FROM PUBLIC;
CREATE TABLE stage5_fixture.plan_revisions (
    tier text NOT NULL CHECK (tier IN ('gold', 'silver')),
    revision integer NOT NULL CHECK (revision > 0),
    preview_label text NOT NULL,
    PRIMARY KEY (tier, revision)
);
CREATE TABLE stage5_fixture.approvals (
    id text PRIMARY KEY CHECK (id ~ '^case-[a-z]+$'),
    tier text NOT NULL,
    revision integer NOT NULL,
    term text NOT NULL CHECK (term IN ('monthly', 'yearly')),
    approved_at timestamptz NOT NULL,
    FOREIGN KEY (tier, revision) REFERENCES stage5_fixture.plan_revisions (tier, revision)
);
CREATE TABLE stage5_fixture.setup_evidence (
    approval_id text PRIMARY KEY REFERENCES stage5_fixture.approvals (id),
    password_ready boolean NOT NULL,
    mfa_ready boolean NOT NULL
);
CREATE TABLE stage5_fixture.terms (
    approval_id text PRIMARY KEY REFERENCES stage5_fixture.approvals (id),
    effective_at timestamptz NOT NULL
);
CREATE TABLE stage5_fixture.audit (
    approval_id text PRIMARY KEY REFERENCES stage5_fixture.terms (approval_id),
    event text NOT NULL CHECK (event = 'synthetic.activated'),
    occurred_at timestamptz NOT NULL
);

-- Trusted fixture caller and seeded evidence only. Never copy into a live
-- authorization path: there is no user identity, proof, or access grant here.
CREATE FUNCTION stage5_fixture.activate(target text) RETURNS timestamptz
LANGUAGE plpgsql SECURITY INVOKER SET search_path = pg_catalog AS $fn$
DECLARE
    chosen stage5_fixture.approvals%ROWTYPE;
    started timestamptz;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended('stage5-synthetic-approval:' || target, 0));
    SELECT effective_at INTO started FROM stage5_fixture.terms WHERE approval_id = target;
    IF FOUND THEN
        RETURN started;
    END IF;
    SELECT a.* INTO chosen
    FROM stage5_fixture.approvals AS a
    JOIN stage5_fixture.setup_evidence AS s ON s.approval_id = a.id
    WHERE a.id = target AND s.password_ready AND s.mfa_ready;
    IF NOT FOUND THEN
        RETURN NULL;
    END IF;
    started := clock_timestamp();
    IF started <= chosen.approved_at THEN
        RAISE EXCEPTION 'Fixture clock must follow approval';
    END IF;
    INSERT INTO stage5_fixture.terms (approval_id, effective_at) VALUES (target, started);
    INSERT INTO stage5_fixture.audit (approval_id, event, occurred_at)
    VALUES (target, 'synthetic.activated', started);
    RETURN started;
END
$fn$;
REVOKE EXECUTE ON FUNCTION stage5_fixture.activate(text) FROM PUBLIC;
GRANT USAGE ON SCHEMA stage5_fixture TO stage5_fixture_runner;
GRANT SELECT ON stage5_fixture.plan_revisions, stage5_fixture.approvals, stage5_fixture.setup_evidence,
    stage5_fixture.terms, stage5_fixture.audit TO stage5_fixture_runner;
GRANT INSERT ON stage5_fixture.terms, stage5_fixture.audit TO stage5_fixture_runner;
GRANT EXECUTE ON FUNCTION stage5_fixture.activate(text) TO stage5_fixture_runner;

INSERT INTO stage5_fixture.plan_revisions VALUES ('gold', 1, 'Synthetic Gold v1'), ('silver', 1, 'Synthetic Silver v1');
INSERT INTO stage5_fixture.approvals VALUES
    ('case-race', 'gold', 1, 'yearly', clock_timestamp() - interval '1 minute'),
    ('case-noauth', 'gold', 1, 'monthly', clock_timestamp() - interval '1 minute'),
    ('case-rollback', 'silver', 1, 'monthly', clock_timestamp() - interval '1 minute'),
    ('case-audit', 'silver', 1, 'monthly', clock_timestamp() - interval '1 minute');
INSERT INTO stage5_fixture.setup_evidence VALUES ('case-race', true, true),
    ('case-noauth', true, false), ('case-rollback', true, true), ('case-audit', true, true);
-- A later catalog version may coexist; it never rewrites an approved term.
INSERT INTO stage5_fixture.plan_revisions VALUES ('gold', 2, 'Synthetic Gold v2');
COMMIT;
