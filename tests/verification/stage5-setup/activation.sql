\set ON_ERROR_STOP on
SET ROLE setup_fixture_owner;

-- Synthetic projections only. These tables never connect to the Laravel IAM or billing schemas.
CREATE TABLE setup_fixture.activation_plan (
    revision integer PRIMARY KEY,
    tier text NOT NULL CHECK (tier IN ('silver', 'gold')),
    period text NOT NULL CHECK (period IN ('monthly', 'yearly')),
    UNIQUE (revision, tier, period)
);
INSERT INTO setup_fixture.activation_plan VALUES (5, 'gold', 'yearly'), (6, 'silver', 'monthly');

CREATE TABLE setup_fixture.lab_manager (
    application_id text PRIMARY KEY,
    approval_revision integer NOT NULL,
    recipient_ref text NOT NULL,
    granted_at timestamptz NOT NULL,
    authority text NOT NULL DEFAULT 'new_setup' CHECK (authority IN ('new_setup', 'existing_manager')),
    setup_revision integer,
    CHECK ((authority = 'new_setup' AND setup_revision IS NOT NULL AND setup_revision = approval_revision)
        OR (authority = 'existing_manager' AND setup_revision IS NULL)),
    UNIQUE (application_id, granted_at),
    FOREIGN KEY (application_id) REFERENCES setup_fixture.approval (id),
    FOREIGN KEY (application_id, setup_revision) REFERENCES setup_fixture.context (application_id, revision)
);
CREATE TABLE setup_fixture.subscription_start (
    application_id text PRIMARY KEY,
    plan_revision integer NOT NULL,
    tier text NOT NULL,
    period text NOT NULL,
    started_at timestamptz NOT NULL,
    UNIQUE (application_id, started_at),
    FOREIGN KEY (plan_revision, tier, period) REFERENCES setup_fixture.activation_plan (revision, tier, period),
    FOREIGN KEY (application_id, started_at) REFERENCES setup_fixture.lab_manager (application_id, granted_at)
);
CREATE TABLE setup_fixture.activation_audit (
    application_id text PRIMARY KEY,
    event_at timestamptz NOT NULL,
    action text NOT NULL CHECK (action = 'fixture_lab_activated'),
    FOREIGN KEY (application_id, event_at) REFERENCES setup_fixture.subscription_start (application_id, started_at)
);

-- Private writer. Both wrappers must validate their own authority before it is called.
CREATE FUNCTION setup_fixture.commit_lab(case_id text, case_revision integer, authority_kind text)
RETURNS TABLE (started_at timestamptz, chosen_plan_revision integer, tier text, period text)
LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    approved_case setup_fixture.approval%ROWTYPE;
    chosen setup_fixture.activation_plan%ROWTYPE;
    activation_at timestamptz;
BEGIN
    SELECT * INTO approved_case FROM setup_fixture.approval a WHERE a.id = case_id FOR UPDATE;
    IF NOT FOUND OR approved_case.revision <> case_revision OR NOT approved_case.approved
       OR approved_case.held OR NOT approved_case.email_verified THEN RETURN; END IF;
    SELECT * INTO chosen FROM setup_fixture.activation_plan p WHERE p.revision = approved_case.plan_revision FOR SHARE;
    IF NOT FOUND THEN RETURN; END IF;

    IF EXISTS (SELECT 1 FROM setup_fixture.lab_manager m WHERE m.application_id = case_id) THEN
        -- A different approval revision cannot replace or rediscover a prior entitlement.
        RETURN QUERY SELECT s.started_at, s.plan_revision, s.tier, s.period
          FROM setup_fixture.lab_manager m
          JOIN setup_fixture.subscription_start s USING (application_id)
          JOIN setup_fixture.activation_audit a USING (application_id)
         WHERE m.application_id = case_id AND m.approval_revision = case_revision
           AND m.authority = authority_kind AND m.recipient_ref = approved_case.recipient_ref AND s.plan_revision = chosen.revision;
        RETURN;
    END IF;

    activation_at := clock_timestamp();
    INSERT INTO setup_fixture.lab_manager (application_id, approval_revision, recipient_ref, granted_at, authority, setup_revision)
    VALUES (case_id, case_revision, approved_case.recipient_ref, activation_at, authority_kind,
            CASE WHEN authority_kind = 'new_setup' THEN case_revision ELSE NULL END);
    INSERT INTO setup_fixture.subscription_start (application_id, plan_revision, tier, period, started_at)
    VALUES (case_id, chosen.revision, chosen.tier, chosen.period, activation_at);
    INSERT INTO setup_fixture.activation_audit (application_id, event_at, action)
    VALUES (case_id, activation_at, 'fixture_lab_activated');
    RETURN QUERY SELECT activation_at, chosen.revision, chosen.tier, chosen.period;
END;
$$;
REVOKE ALL ON FUNCTION setup_fixture.commit_lab(text, integer, text) FROM PUBLIC;

CREATE FUNCTION setup_fixture.activate_lab(key_digest text)
RETURNS TABLE (started_at timestamptz, chosen_plan_revision integer, tier text, period text)
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE ctx setup_fixture.context%ROWTYPE;
BEGIN
    IF NOT setup_fixture.lock_setup_context(key_digest) THEN RETURN; END IF;
    SELECT * INTO ctx FROM setup_fixture.context c WHERE c.digest = key_digest;
    IF NOT EXISTS (
        SELECT 1 FROM setup_fixture.enrollment e
        WHERE e.context_digest = key_digest AND e.verified_at IS NOT NULL
    ) THEN RETURN; END IF;
    RETURN QUERY SELECT * FROM setup_fixture.commit_lab(ctx.application_id, ctx.revision, 'new_setup');
END;
$$;
REVOKE ALL ON FUNCTION setup_fixture.activate_lab(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION setup_fixture.activate_lab(text) TO setup_exchange;
RESET ROLE;
