-- Only in the disposable registration rehearsal. No production roles or tables.
BEGIN;
DO $fixture$
BEGIN
    IF current_database() <> 'li_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Registration activation requires its disposable DB';
    END IF;
END
$fixture$;
CREATE TABLE lab_registration.fixture_manager_setup (
    application_id lab_registration.ref PRIMARY KEY,
    approval_revision bigint NOT NULL,
    digest text UNIQUE CHECK (digest COLLATE "C" ~ '^[a-f0-9]{64}$'),
    expires_at timestamptz NOT NULL,
    accepted_at timestamptz,
    CHECK ((digest IS NULL) = (accepted_at IS NOT NULL)),
    FOREIGN KEY (application_id, approval_revision) REFERENCES lab_registration.approval_decisions(application_id,revision)
);
CREATE TABLE lab_registration.fixture_subscription_starts (
    organization_id char(26) PRIMARY KEY REFERENCES public.organizations(id),
    application_id lab_registration.ref UNIQUE REFERENCES lab_registration.fixture_manager_setup(application_id),
    membership_id char(26) NOT NULL,
    tier text NOT NULL,
    term text NOT NULL,
    started_at timestamptz NOT NULL,
    FOREIGN KEY (organization_id,membership_id) REFERENCES public.organization_memberships(organization_id,id)
        DEFERRABLE INITIALLY DEFERRED
);
REVOKE ALL ON lab_registration.fixture_manager_setup, lab_registration.fixture_subscription_starts FROM PUBLIC;
GRANT SELECT, UPDATE(digest, accepted_at) ON lab_registration.fixture_manager_setup TO li_review_fixture;
GRANT INSERT ON lab_registration.fixture_subscription_starts TO li_review_fixture;
GRANT SELECT (existing_manager_id, first_organization_id, target_organization_id)
    ON lab_registration.approval_cases TO li_review_fixture;

CREATE FUNCTION lab_registration.take_fixture_setup(
    case_ref lab_registration.ref, actor text, mode_epoch bigint, proof_digest text, proposed_membership lab_registration.ref
) RETURNS TABLE(target_id text, first_id text, reviewer_id text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE
    pending lab_registration.fixture_manager_setup%ROWTYPE;
    decision lab_registration.approval_decisions%ROWTYPE;
    review lab_registration.review_evidence%ROWTYPE;
    accepted_time timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Activation requires a current transaction' USING ERRCODE='25000';
    END IF;
    IF actor IS NULL OR actor COLLATE "C" !~ '^[0-7][0-9a-hjkmnp-tv-z]{25}$' THEN RETURN; END IF;
    PERFORM 1 FROM public.web_login_mode_state WHERE id=1 AND mode='separated' AND epoch=mode_epoch FOR SHARE;
    IF NOT FOUND THEN RETURN; END IF;
    IF EXISTS (SELECT 1 FROM public.platform_role_assignments WHERE user_id=actor AND role_key='super_admin')
    THEN RETURN; END IF;
    SELECT c.target_organization_id,c.first_organization_id INTO target_id,first_id
        FROM lab_registration.approval_cases c
        WHERE c.application_id=case_ref AND c.existing_manager_id=upper(actor) FOR UPDATE;
    IF NOT FOUND OR first_id IS NULL THEN RETURN; END IF;
    SELECT s.* INTO pending FROM lab_registration.fixture_manager_setup s WHERE s.application_id=case_ref FOR UPDATE;
    accepted_time := clock_timestamp();
    IF NOT FOUND OR pending.accepted_at IS NOT NULL OR accepted_time >= pending.expires_at
        OR pending.digest IS DISTINCT FROM proof_digest THEN RETURN; END IF;
    SELECT d.* INTO decision FROM lab_registration.approval_decisions d WHERE d.application_id=case_ref
        ORDER BY d.revision DESC LIMIT 1;
    IF NOT FOUND OR decision.event <> 'approved' OR decision.revision <> pending.approval_revision THEN RETURN; END IF;
    SELECT e.* INTO review FROM lab_registration.review_evidence e WHERE e.application_id=case_ref
        ORDER BY e.revision DESC LIMIT 1;
    IF NOT FOUND OR review.state <> 'submitted' OR review.revision IS DISTINCT FROM decision.evidence_revision
        OR review.licence_check_ref IS NULL OR review.authority_check_ref IS NULL OR review.duplicate_state <> 'clear' THEN RETURN; END IF;

    reviewer_id := lower(decision.reviewer_id);
    UPDATE lab_registration.fixture_manager_setup SET digest=NULL, accepted_at=accepted_time WHERE application_id=case_ref;
    INSERT INTO lab_registration.fixture_subscription_starts
        (organization_id,application_id,membership_id,tier,term,started_at)
    VALUES (target_id,case_ref,proposed_membership,decision.tier,decision.term,accepted_time);
    RETURN NEXT;
END;
$$;
ALTER FUNCTION lab_registration.take_fixture_setup(lab_registration.ref,text,bigint,text,lab_registration.ref)
    OWNER TO li_review_fixture;
REVOKE ALL ON FUNCTION lab_registration.take_fixture_setup(lab_registration.ref,text,bigint,text,lab_registration.ref)
    FROM PUBLIC;
GRANT EXECUTE ON FUNCTION lab_registration.take_fixture_setup(lab_registration.ref,text,bigint,text,lab_registration.ref)
    TO li_app;
COMMIT;
