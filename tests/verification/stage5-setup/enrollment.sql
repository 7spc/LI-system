\set ON_ERROR_STOP on
SET ROLE setup_fixture_owner;

CREATE TABLE setup_fixture.enrollment (
    context_digest text PRIMARY KEY REFERENCES setup_fixture.context (digest),
    password_hash text NOT NULL CHECK (password_hash LIKE '$argon2id$%' AND length(password_hash) <= 200),
    sealed_seed text NOT NULL CHECK (sealed_seed ~ '^[0-9a-f]{120}$'),
    attempts smallint NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    verified_at timestamptz CHECK (verified_at IS NULL OR attempts > 0)
);

CREATE FUNCTION setup_fixture.lock_setup_context(key_digest text)
RETURNS boolean
LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    ctx setup_fixture.context%ROWTYPE;
    candidate setup_fixture.approval%ROWTYPE;
BEGIN
    SELECT * INTO ctx FROM setup_fixture.context WHERE digest = key_digest;
    IF NOT FOUND THEN RETURN false; END IF;
    SELECT * INTO candidate FROM setup_fixture.approval WHERE id = ctx.application_id FOR UPDATE;
    IF NOT FOUND OR NOT candidate.approved OR NOT candidate.email_verified OR candidate.held
        OR candidate.identity_kind <> 'new' OR candidate.revision <> ctx.revision THEN
        RETURN false;
    END IF;
    RETURN EXISTS (
        SELECT 1 FROM setup_fixture.context c
        JOIN setup_fixture.proof p USING (application_id, revision)
        WHERE c.digest = key_digest AND c.expires_at > clock_timestamp()
          AND p.recipient_ref = candidate.recipient_ref AND p.plan_revision = candidate.plan_revision
          AND p.consumed_at IS NOT NULL
    );
END;
$$;

CREATE FUNCTION setup_fixture.may_begin_enrollment(key_digest text)
RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NOT setup_fixture.lock_setup_context(key_digest) THEN RETURN false; END IF;
    RETURN NOT EXISTS (SELECT 1 FROM setup_fixture.enrollment WHERE context_digest = key_digest);
END;
$$;

CREATE FUNCTION setup_fixture.begin_enrollment(key_digest text, pass_hash text, seed_cipher text)
RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NOT setup_fixture.lock_setup_context(key_digest) THEN RETURN false; END IF;
    INSERT INTO setup_fixture.enrollment (context_digest, password_hash, sealed_seed)
    VALUES (key_digest, pass_hash, seed_cipher) ON CONFLICT (context_digest) DO NOTHING;
    RETURN FOUND;
END;
$$;

CREATE FUNCTION setup_fixture.reserve_factor_attempt(key_digest text)
RETURNS TABLE (seed_cipher text, attempt smallint)
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NOT setup_fixture.lock_setup_context(key_digest) THEN RETURN; END IF;
    RETURN QUERY UPDATE setup_fixture.enrollment e
       SET attempts = e.attempts + 1
     WHERE e.context_digest = key_digest AND e.verified_at IS NULL AND e.attempts < 5
     RETURNING e.sealed_seed, e.attempts;
END;
$$;

CREATE FUNCTION setup_fixture.confirm_factor(key_digest text, attempt_number smallint)
RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF NOT setup_fixture.lock_setup_context(key_digest) THEN RETURN false; END IF;
    UPDATE setup_fixture.enrollment AS e SET verified_at = clock_timestamp()
     WHERE e.context_digest = key_digest AND e.verified_at IS NULL
       AND e.attempts = attempt_number AND attempt_number > 0;
    RETURN FOUND;
END;
$$;

REVOKE ALL ON FUNCTION setup_fixture.lock_setup_context(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.may_begin_enrollment(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.begin_enrollment(text, text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.reserve_factor_attempt(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION setup_fixture.confirm_factor(text, smallint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION setup_fixture.may_begin_enrollment(text) TO setup_exchange;
GRANT EXECUTE ON FUNCTION setup_fixture.begin_enrollment(text, text, text) TO setup_exchange;
GRANT EXECUTE ON FUNCTION setup_fixture.reserve_factor_attempt(text) TO setup_exchange;
GRANT EXECUTE ON FUNCTION setup_fixture.confirm_factor(text, smallint) TO setup_exchange;
RESET ROLE;
