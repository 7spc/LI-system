\set ON_ERROR_STOP on
\if :{?fixture_database}
\else
\set fixture_database li_stage5_setup_fixture
\endif
CREATE ROLE setup_exchange LOGIN;
CREATE ROLE setup_issuer LOGIN;
CREATE ROLE setup_fixture_owner NOLOGIN;
REVOKE ALL ON DATABASE :"fixture_database" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"fixture_database" TO setup_exchange, setup_issuer;
GRANT CREATE ON DATABASE :"fixture_database" TO setup_fixture_owner;
SET ROLE setup_fixture_owner;
CREATE SCHEMA setup_fixture;
REVOKE ALL ON SCHEMA setup_fixture FROM PUBLIC;
GRANT USAGE ON SCHEMA setup_fixture TO setup_exchange, setup_issuer;

CREATE TABLE setup_fixture.approval (
    id text PRIMARY KEY,
    revision integer NOT NULL CHECK (revision > 0),
    recipient_ref text NOT NULL,
    plan_revision integer NOT NULL CHECK (plan_revision > 0),
    approved boolean NOT NULL,
    email_verified boolean NOT NULL,
    held boolean NOT NULL,
    identity_kind text NOT NULL CHECK (identity_kind IN ('new', 'existing', 'suspended', 'platform'))
);
CREATE FUNCTION setup_fixture.advance_approval_revision()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NEW.id <> OLD.id OR NEW.revision <= OLD.revision THEN
        RAISE EXCEPTION 'fixture approval changes must advance the revision';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER approval_revision
BEFORE UPDATE ON setup_fixture.approval
FOR EACH ROW EXECUTE FUNCTION setup_fixture.advance_approval_revision();
REVOKE ALL ON FUNCTION setup_fixture.advance_approval_revision() FROM PUBLIC;

CREATE TABLE setup_fixture.proof (
    digest text PRIMARY KEY CHECK (digest ~ '^[0-9a-f]{64}$'),
    application_id text NOT NULL REFERENCES setup_fixture.approval (id),
    revision integer NOT NULL,
    recipient_ref text NOT NULL,
    plan_revision integer NOT NULL,
    purpose text NOT NULL CHECK (purpose = 'new-lab-manager-setup-v1'),
    expires_at timestamptz NOT NULL,
    consumed_at timestamptz,
    UNIQUE (application_id, revision)
);
CREATE TABLE setup_fixture.context (
    digest text PRIMARY KEY CHECK (digest ~ '^[0-9a-f]{64}$'),
    application_id text NOT NULL,
    revision integer NOT NULL,
    expires_at timestamptz NOT NULL,
    UNIQUE (application_id, revision),
    FOREIGN KEY (application_id, revision) REFERENCES setup_fixture.proof (application_id, revision)
);

CREATE FUNCTION setup_fixture.issue(case_id text, proof_digest text)
RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE candidate setup_fixture.approval%ROWTYPE;
BEGIN
    SELECT * INTO candidate FROM setup_fixture.approval WHERE id = case_id FOR UPDATE;
    IF NOT FOUND OR NOT candidate.approved OR NOT candidate.email_verified
        OR candidate.held OR candidate.identity_kind <> 'new' THEN
        RETURN false;
    END IF;
    INSERT INTO setup_fixture.proof (
        digest, application_id, revision, recipient_ref, plan_revision, purpose, expires_at
    ) VALUES (
        proof_digest, candidate.id, candidate.revision, candidate.recipient_ref,
        candidate.plan_revision, 'new-lab-manager-setup-v1', clock_timestamp() + interval '10 minutes'
    ) ON CONFLICT (application_id, revision) DO NOTHING;
    RETURN FOUND;
END;
$$;

CREATE FUNCTION setup_fixture.exchange(proof_digest text, context_digest text)
RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    case_id text;
    candidate setup_fixture.approval%ROWTYPE;
    checked_at timestamptz;
BEGIN
    SELECT application_id INTO case_id FROM setup_fixture.proof WHERE digest = proof_digest;
    IF NOT FOUND THEN RETURN false; END IF;
    -- Lock the same authoritative row as the issuer before revalidating and consuming.
    SELECT * INTO candidate FROM setup_fixture.approval WHERE id = case_id FOR UPDATE;
    IF NOT FOUND OR NOT candidate.approved OR NOT candidate.email_verified
        OR candidate.held OR candidate.identity_kind <> 'new' THEN
        RETURN false;
    END IF;
    checked_at := clock_timestamp();
    UPDATE setup_fixture.proof
       SET consumed_at = checked_at
     WHERE digest = proof_digest AND application_id = candidate.id
       AND revision = candidate.revision AND recipient_ref = candidate.recipient_ref
       AND plan_revision = candidate.plan_revision AND purpose = 'new-lab-manager-setup-v1'
       AND expires_at > checked_at AND consumed_at IS NULL;
    IF NOT FOUND THEN RETURN false; END IF;
    INSERT INTO setup_fixture.context (digest, application_id, revision, expires_at)
    VALUES (context_digest, candidate.id, candidate.revision, checked_at + interval '5 minutes');
    RETURN true;
END;
$$;

REVOKE ALL ON FUNCTION setup_fixture.issue(text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.exchange(text, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION setup_fixture.issue(text, text) TO setup_issuer;
GRANT EXECUTE ON FUNCTION setup_fixture.exchange(text, text) TO setup_exchange;

RESET ROLE;
