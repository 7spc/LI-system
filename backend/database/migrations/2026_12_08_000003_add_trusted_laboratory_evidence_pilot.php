<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('PostgreSQL is required.');
        }

        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.verified_licence_issuers (
    id lab_registration.ref PRIMARY KEY,
    accepting_reviews boolean NOT NULL DEFAULT false,
    matching_key_tag text NOT NULL CHECK (matching_key_tag COLLATE "C" ~ '^[a-f0-9]{64}$')
);

CREATE TABLE lab_registration.licence_review_claims (
    application_id lab_registration.ref PRIMARY KEY,
    evidence_revision bigint NOT NULL,
    issuer_id lab_registration.ref NOT NULL REFERENCES lab_registration.verified_licence_issuers (id),
    fingerprint text NOT NULL CHECK (fingerprint COLLATE "C" ~ '^[a-f0-9]{64}$'),
    FOREIGN KEY (application_id, evidence_revision)
        REFERENCES lab_registration.review_evidence (application_id, revision)
);
CREATE INDEX licence_review_matching_idx ON lab_registration.licence_review_claims (issuer_id, fingerprint);
CREATE TRIGGER licence_review_claims_immutable BEFORE UPDATE OR DELETE
    ON lab_registration.licence_review_claims FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER licence_review_claims_no_truncate BEFORE TRUNCATE
    ON lab_registration.licence_review_claims FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE FUNCTION lab_registration.attest_laboratory_evidence(
    actor text, version bigint, epoch bigint, target text, expected_review bigint, issuer text,
    match_digest text, key_tag text, licence_event text, authority_event text, match_event text, audit_id text
) RETURNS text LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    prior lab_registration.review_evidence%ROWTYPE;
    match_state text;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Laboratory review requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor, version, epoch);
    IF match_digest IS NULL OR match_digest COLLATE "C" !~ '^[a-f0-9]{64}$' THEN
        RETURN 'unavailable';
    END IF;

    PERFORM 1 FROM lab_registration.verified_licence_issuers i
        WHERE i.id = issuer::lab_registration.ref AND i.accepting_reviews AND i.matching_key_tag = key_tag FOR SHARE;
    IF NOT FOUND THEN
        RETURN 'unavailable';
    END IF;

    -- A committed claim is seen by the next writer for this issuer/number.
    -- A hash collision only serializes unrelated claims; the lookup is exact.
    PERFORM pg_advisory_xact_lock(hashtextextended('li.registration.licence.v1:' || issuer || ':' || match_digest, 0));
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target::lab_registration.ref FOR UPDATE;
    IF NOT FOUND THEN
        RETURN 'unavailable';
    END IF;
    SELECT e.* INTO prior FROM lab_registration.review_evidence e
        WHERE e.application_id = target::lab_registration.ref ORDER BY e.revision DESC LIMIT 1;
    IF NOT FOUND OR prior.revision IS DISTINCT FROM expected_review OR prior.state <> 'submitted'
        OR prior.duplicate_state <> 'unchecked' OR prior.reviewer_id IS NOT NULL
        OR EXISTS (SELECT 1 FROM lab_registration.licence_review_claims c WHERE c.application_id = prior.application_id)
        OR EXISTS (SELECT 1 FROM lab_registration.current_decisions d
            WHERE d.application_id = prior.application_id AND d.event = 'approved') THEN
        RETURN 'unavailable';
    END IF;

    match_state := CASE WHEN EXISTS (
        SELECT 1 FROM lab_registration.licence_review_claims c
            WHERE c.issuer_id = issuer::lab_registration.ref AND c.fingerprint = match_digest
    ) THEN 'held' ELSE 'clear' END;

    INSERT INTO lab_registration.review_evidence (
        application_id, revision, state, governorate_id, district_id, subdistrict_id, email_verification_ref,
        licence_check_ref, authority_check_ref, duplicate_state, duplicate_check_ref, reviewer_id
    ) VALUES (
        prior.application_id, prior.revision + 1, prior.state, prior.governorate_id, prior.district_id,
        prior.subdistrict_id, prior.email_verification_ref, licence_event::lab_registration.ref,
        authority_event::lab_registration.ref, match_state, match_event::lab_registration.ref, upper(actor)::lab_registration.ref
    );
    INSERT INTO lab_registration.licence_review_claims (application_id, evidence_revision, issuer_id, fingerprint)
        VALUES (prior.application_id, prior.revision + 1, issuer::lab_registration.ref, match_digest);
    INSERT INTO public.audit_events(id, actor_id, event, target_id)
        VALUES (audit_id::lab_registration.ref, actor::char(26), 'registration.evidence.attested', prior.application_id);
    RETURN match_state;
END;
$$;
REVOKE ALL ON lab_registration.licence_review_claims, lab_registration.verified_licence_issuers FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.attest_laboratory_evidence(text, bigint, bigint, text, bigint, text, text, text, text, text, text, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Laboratory evidence claims are forward-only; use reviewed recovery.');
    }
};
