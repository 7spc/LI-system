\set ON_ERROR_STOP on
SET ROLE setup_fixture_owner;

CREATE TABLE setup_fixture.existing_identity (
    id text PRIMARY KEY,
    active boolean NOT NULL,
    platform_history boolean NOT NULL,
    security_version integer NOT NULL CHECK (security_version > 0),
    password_hash text NOT NULL CHECK (password_hash LIKE '$argon2id$%'),
    sealed_seed text NOT NULL CHECK (sealed_seed ~ '^[0-9a-f]{120}$')
);
CREATE TABLE setup_fixture.ordinary_session (
    digest text PRIMARY KEY CHECK (digest ~ '^[0-9a-f]{64}$'),
    identity_id text NOT NULL REFERENCES setup_fixture.existing_identity (id),
    security_version integer NOT NULL,
    expires_at timestamptz NOT NULL,
    revoked boolean NOT NULL DEFAULT false
);
CREATE TABLE setup_fixture.existing_attempt (
    application_id text NOT NULL REFERENCES setup_fixture.approval (id),
    approval_revision integer NOT NULL,
    attempts integer NOT NULL CHECK (attempts BETWEEN 1 AND 5),
    PRIMARY KEY (application_id, approval_revision)
);
CREATE TABLE setup_fixture.existing_confirmation (
    application_id text PRIMARY KEY REFERENCES setup_fixture.approval (id),
    approval_revision integer NOT NULL,
    identity_id text NOT NULL REFERENCES setup_fixture.existing_identity (id),
    session_digest text NOT NULL REFERENCES setup_fixture.ordinary_session (digest),
    code_step bigint NOT NULL,
    UNIQUE (identity_id, code_step)
);

CREATE FUNCTION setup_fixture.lock_existing_manager(session_key text, case_id text)
RETURNS text LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    approved_case setup_fixture.approval%ROWTYPE;
    manager setup_fixture.existing_identity%ROWTYPE;
    candidate setup_fixture.ordinary_session%ROWTYPE;
BEGIN
    SELECT * INTO approved_case FROM setup_fixture.approval a WHERE a.id = case_id FOR UPDATE;
    IF NOT FOUND OR NOT approved_case.approved OR approved_case.held OR NOT approved_case.email_verified
        OR approved_case.identity_kind <> 'existing' THEN RETURN NULL; END IF;

    SELECT * INTO manager FROM setup_fixture.existing_identity i WHERE i.id = approved_case.recipient_ref FOR UPDATE;
    IF NOT FOUND OR NOT manager.active OR manager.platform_history THEN RETURN NULL; END IF;
    SELECT * INTO candidate FROM setup_fixture.ordinary_session s WHERE s.digest = session_key
      AND s.identity_id = manager.id FOR UPDATE;
    IF NOT FOUND OR candidate.revoked OR candidate.expires_at <= clock_timestamp()
        OR candidate.security_version <> manager.security_version THEN RETURN NULL; END IF;
    RETURN manager.id;
END;
$$;

CREATE FUNCTION setup_fixture.reserve_existing_attempt(session_key text, case_id text)
RETURNS TABLE (manager_id text, seed_cipher text)
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    actor text;
    rev integer;
BEGIN
    actor := setup_fixture.lock_existing_manager(session_key, case_id);
    IF actor IS NULL THEN RETURN; END IF;
    SELECT a.revision INTO rev FROM setup_fixture.approval a WHERE a.id = case_id;
    INSERT INTO setup_fixture.existing_attempt AS e VALUES (case_id, rev, 1)
    ON CONFLICT (application_id, approval_revision) DO UPDATE SET attempts = e.attempts + 1
    WHERE e.attempts < 5;
    IF NOT FOUND THEN RETURN; END IF;
    RETURN QUERY SELECT i.id, i.sealed_seed FROM setup_fixture.existing_identity i WHERE i.id = actor;
END;
$$;

CREATE FUNCTION setup_fixture.finish_existing_manager(session_key text, case_id text, checked_step bigint)
RETURNS TABLE (started_at timestamptz, chosen_plan_revision integer, tier text, period text)
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    actor text;
    rev integer;
    current_step bigint;
BEGIN
    actor := setup_fixture.lock_existing_manager(session_key, case_id);
    IF actor IS NULL THEN RETURN; END IF;
    SELECT a.revision INTO rev FROM setup_fixture.approval a WHERE a.id = case_id;
    IF EXISTS (SELECT 1 FROM setup_fixture.existing_confirmation c WHERE c.application_id = case_id
        AND c.approval_revision = rev AND c.identity_id = actor AND c.session_digest = session_key) THEN
        -- Return an existing result only; this path cannot grant anything.
        RETURN QUERY SELECT s.started_at, s.plan_revision, s.tier, s.period
          FROM setup_fixture.lab_manager m JOIN setup_fixture.subscription_start s USING (application_id)
          JOIN setup_fixture.activation_audit a USING (application_id)
          WHERE m.application_id = case_id AND m.approval_revision = rev AND m.recipient_ref = actor
            AND m.authority = 'existing_manager';
        RETURN;
    END IF;
    current_step := floor(extract(epoch FROM clock_timestamp()) / 30)::bigint;
    IF checked_step IS NULL OR checked_step NOT BETWEEN current_step - 1 AND current_step + 1
       OR EXISTS (SELECT 1 FROM setup_fixture.existing_confirmation c WHERE c.identity_id = actor
                  AND c.code_step >= checked_step)
       OR NOT EXISTS (SELECT 1 FROM setup_fixture.existing_attempt e
                      WHERE e.application_id = case_id AND e.approval_revision = rev)
       THEN RETURN; END IF;

    INSERT INTO setup_fixture.existing_confirmation
        (application_id, approval_revision, identity_id, session_digest, code_step)
    VALUES (case_id, rev, actor, session_key, checked_step) ON CONFLICT DO NOTHING;
    IF NOT FOUND THEN RETURN; END IF;
    RETURN QUERY SELECT * FROM setup_fixture.commit_lab(case_id, rev, 'existing_manager');
END;
$$;

REVOKE ALL ON FUNCTION setup_fixture.lock_existing_manager(text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.reserve_existing_attempt(text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.finish_existing_manager(text, text, bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION setup_fixture.reserve_existing_attempt(text, text) TO setup_exchange;
GRANT EXECUTE ON FUNCTION setup_fixture.finish_existing_manager(text, text, bigint) TO setup_exchange;
RESET ROLE;
