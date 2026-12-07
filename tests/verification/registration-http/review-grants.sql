-- Test fixture only; never provision this role, evidence registry or API live.
BEGIN;
DO $fixture$
BEGIN
    IF current_database() <> 'li_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Registration review requires its disposable DB';
    END IF;
END
$fixture$;

CREATE ROLE li_review_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
GRANT USAGE ON SCHEMA lab_registration, public TO li_review_fixture;
GRANT SELECT (application_id), UPDATE (application_id) ON lab_registration.approval_cases TO li_review_fixture;
GRANT SELECT, INSERT ON lab_registration.review_evidence, lab_registration.approval_decisions TO li_review_fixture;
GRANT SELECT, UPDATE (id) ON public.web_login_mode_state, public.platform_role_assignments TO li_review_fixture;

-- Private, owner-seeded evidence; a reviewer cannot supply self-certified references.
CREATE TABLE lab_registration.fixture_evidence_source (
    application_id lab_registration.ref PRIMARY KEY REFERENCES lab_registration.approval_cases(application_id),
    issuer text NOT NULL,
    licence_number text NOT NULL,
    licence_ref lab_registration.ref NOT NULL UNIQUE,
    authority_ref lab_registration.ref NOT NULL UNIQUE,
    duplicate_ref lab_registration.ref NOT NULL UNIQUE
);
CREATE INDEX fixture_licence_match ON lab_registration.fixture_evidence_source(issuer, licence_number);
REVOKE ALL ON lab_registration.fixture_evidence_source FROM PUBLIC;
GRANT SELECT ON lab_registration.fixture_evidence_source TO li_review_fixture;

CREATE FUNCTION lab_registration.read_fixture_review(target lab_registration.ref)
RETURNS TABLE(revision bigint, duplicate_state text, has_approval boolean)
LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
    SELECT e.revision, e.duplicate_state,
           EXISTS (SELECT 1 FROM (SELECT d.event, d.evidence_revision FROM lab_registration.approval_decisions d
               WHERE d.application_id=target ORDER BY d.revision DESC LIMIT 1) latest
               WHERE latest.event='approved' AND latest.evidence_revision=e.revision
                 AND e.licence_check_ref IS NOT NULL AND e.authority_check_ref IS NOT NULL AND e.duplicate_state='clear')
    FROM (SELECT * FROM lab_registration.review_evidence WHERE application_id=target
        ORDER BY revision DESC LIMIT 1) e
    WHERE e.state='submitted';
$$;

CREATE FUNCTION lab_registration.record_fixture_review(
    target lab_registration.ref, seen_revision bigint, reviewer text,
    operation lab_registration.ref, session_epoch bigint, selected_tier text, selected_term text
) RETURNS text LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE
    current_evidence lab_registration.review_evidence%ROWTYPE;
    source lab_registration.fixture_evidence_source%ROWTYPE;
    matched boolean;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Review requires a current transaction' USING ERRCODE='25000';
    END IF;

    IF reviewer IS NULL OR reviewer COLLATE "C" !~ '^[0-7][0-9a-hjkmnp-tv-z]{25}$' THEN
        RETURN 'denied';
    END IF;

    -- The application already locked/revalidated the identity while consuming TOTP.
    -- Lock policy and grant rows before the case so concurrent changes serialize.
    PERFORM 1 FROM public.web_login_mode_state
        WHERE id=1 AND mode='separated' AND epoch=session_epoch FOR SHARE;
    IF NOT FOUND THEN RETURN 'denied'; END IF;
    PERFORM 1 FROM public.platform_role_assignments
        WHERE user_id=reviewer AND role_key='super_admin' AND revoked_at IS NULL FOR SHARE;
    IF NOT FOUND THEN RETURN 'denied'; END IF;

    PERFORM 1 FROM lab_registration.approval_cases WHERE application_id=target FOR UPDATE;
    IF NOT FOUND THEN RETURN 'missing'; END IF;
    SELECT e.* INTO current_evidence FROM lab_registration.review_evidence e
        WHERE e.application_id=target ORDER BY e.revision DESC LIMIT 1;
    IF NOT FOUND OR current_evidence.state <> 'submitted' THEN RETURN 'missing'; END IF;
    IF seen_revision IS DISTINCT FROM current_evidence.revision OR current_evidence.revision <> 1
        OR current_evidence.duplicate_state <> 'unchecked' THEN
        RETURN 'stale';
    END IF;

    SELECT s.* INTO source FROM lab_registration.fixture_evidence_source s WHERE s.application_id=target;
    IF NOT FOUND THEN RETURN 'missing_evidence'; END IF;

    -- Rehearsal-only matching against the immutable, owner-seeded snapshot.
    -- Public intake requires a shared issuer/licence concurrency boundary.
    SELECT EXISTS (SELECT 1 FROM lab_registration.fixture_evidence_source AS s
        WHERE s.issuer=source.issuer AND s.licence_number=source.licence_number
          AND s.application_id<>target) INTO matched;

    INSERT INTO lab_registration.review_evidence (
        application_id, revision, state, governorate_id, district_id, subdistrict_id,
        email_verification_ref, licence_check_ref, authority_check_ref, duplicate_state, duplicate_check_ref, reviewer_id
    ) VALUES (target, 2, 'submitted', current_evidence.governorate_id, current_evidence.district_id,
        current_evidence.subdistrict_id, current_evidence.email_verification_ref, source.licence_ref,
        source.authority_ref, CASE WHEN matched THEN 'held' ELSE 'clear' END, source.duplicate_ref, upper(reviewer));
    IF matched THEN RETURN 'held_duplicate'; END IF;
    INSERT INTO lab_registration.approval_decisions
        (application_id, revision, operation_id, reviewer_id, event, tier, term, evidence_revision)
    VALUES (target, 1, operation, upper(reviewer), 'approved', selected_tier, selected_term, 2);
    RETURN 'approved_pending_setup';
END;
$$;

ALTER FUNCTION lab_registration.read_fixture_review(lab_registration.ref) OWNER TO li_review_fixture;
ALTER FUNCTION lab_registration.record_fixture_review(lab_registration.ref,bigint,text,lab_registration.ref,bigint,text,text)
    OWNER TO li_review_fixture;
REVOKE ALL ON FUNCTION lab_registration.read_fixture_review(lab_registration.ref) FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.record_fixture_review(lab_registration.ref,bigint,text,lab_registration.ref,bigint,text,text)
    FROM PUBLIC;
GRANT EXECUTE ON FUNCTION lab_registration.read_fixture_review(lab_registration.ref) TO li_app;
GRANT EXECUTE ON FUNCTION lab_registration.record_fixture_review(lab_registration.ref,bigint,text,lab_registration.ref,bigint,text,text)
    TO li_app;
UPDATE public.web_login_mode_state SET mode='separated', epoch=epoch+1 WHERE id=1;
COMMIT;
