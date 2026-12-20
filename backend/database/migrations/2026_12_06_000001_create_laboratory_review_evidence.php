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
CREATE TABLE lab_registration.review_evidence (
    application_id lab_registration.ref NOT NULL
        REFERENCES lab_registration.approval_cases (application_id),
    revision bigint NOT NULL CHECK (revision > 0),
    state text NOT NULL CHECK (state IN ('submitted', 'withdrawn')),
    governorate_id char(26) NOT NULL,
    district_id char(26) NOT NULL,
    subdistrict_id char(26) NOT NULL,
    email_verification_ref lab_registration.ref NOT NULL,
    licence_check_ref lab_registration.ref,
    authority_check_ref lab_registration.ref,
    duplicate_state text NOT NULL CHECK (duplicate_state IN ('unchecked', 'clear', 'held')),
    duplicate_check_ref lab_registration.ref,
    reviewer_id lab_registration.ref,
    recorded_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, revision),
    FOREIGN KEY (governorate_id, district_id) REFERENCES public.districts (governorate_id, id),
    FOREIGN KEY (district_id, subdistrict_id) REFERENCES public.subdistricts (district_id, id),
    CHECK ((duplicate_state = 'unchecked') = (duplicate_check_ref IS NULL)),
    CHECK ((reviewer_id IS NOT NULL) = (
        licence_check_ref IS NOT NULL OR authority_check_ref IS NOT NULL OR duplicate_check_ref IS NOT NULL
    )),
    CHECK (email_verification_ref <> licence_check_ref AND email_verification_ref <> authority_check_ref
        AND email_verification_ref <> duplicate_check_ref AND licence_check_ref <> authority_check_ref
        AND licence_check_ref <> duplicate_check_ref AND authority_check_ref <> duplicate_check_ref)
);

CREATE INDEX review_evidence_district_idx ON lab_registration.review_evidence (governorate_id, district_id);
CREATE INDEX review_evidence_subdistrict_idx ON lab_registration.review_evidence (district_id, subdistrict_id);

CREATE FUNCTION lab_registration.guard_review_evidence_append() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
DECLARE
    prior lab_registration.review_evidence%ROWTYPE;
BEGIN
    PERFORM 1 FROM lab_registration.approval_cases
        WHERE application_id = NEW.application_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration case does not exist' USING ERRCODE = '23503';
    END IF;

    SELECT application_id, revision, state, governorate_id, district_id, subdistrict_id, email_verification_ref,
           licence_check_ref, authority_check_ref, duplicate_state, duplicate_check_ref, reviewer_id, recorded_at INTO prior
        FROM lab_registration.review_evidence
        WHERE application_id = NEW.application_id ORDER BY revision DESC LIMIT 1;

    IF NEW.revision <> COALESCE(prior.revision, 0) + 1
        OR (prior.revision IS NULL AND (NEW.state <> 'submitted' OR NEW.reviewer_id IS NOT NULL))
        OR prior.state = 'withdrawn'
        OR (prior.duplicate_state = 'held' AND NEW.duplicate_state <> 'held')
        OR (prior.revision IS NOT NULL AND NEW.reviewer_id IS NOT NULL AND
            (NEW.governorate_id, NEW.district_id, NEW.subdistrict_id, NEW.email_verification_ref)
            IS DISTINCT FROM
            (prior.governorate_id, prior.district_id, prior.subdistrict_id, prior.email_verification_ref))
    THEN
        RAISE EXCEPTION 'Unexpected registration evidence revision or transition' USING ERRCODE = '23514';
    END IF;

    NEW.recorded_at := clock_timestamp();
    RETURN NEW;
END;
$$;

CREATE TRIGGER review_evidence_append
BEFORE INSERT ON lab_registration.review_evidence
FOR EACH ROW EXECUTE FUNCTION lab_registration.guard_review_evidence_append();

CREATE TRIGGER review_evidence_immutable
BEFORE UPDATE OR DELETE ON lab_registration.review_evidence
FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE TRIGGER review_evidence_no_truncate
BEFORE TRUNCATE ON lab_registration.review_evidence
FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

-- No contact or document references in the summary. Select the latest
-- revision before computing readiness; withdrawn and incomplete rows remain.
CREATE VIEW lab_registration.current_review_evidence AS
SELECT application_id, revision, state, governorate_id, district_id, subdistrict_id, duplicate_state,
    (state = 'submitted' AND licence_check_ref IS NOT NULL AND authority_check_ref IS NOT NULL
        AND duplicate_state = 'clear') AS evidence_complete
FROM (
    SELECT DISTINCT ON (application_id)
        application_id, revision, state, governorate_id, district_id, subdistrict_id,
        licence_check_ref, authority_check_ref, duplicate_state
    FROM lab_registration.review_evidence
    ORDER BY application_id, revision DESC
) AS latest;

REVOKE ALL ON lab_registration.review_evidence, lab_registration.current_review_evidence FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.guard_review_evidence_append() FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Registration review evidence is forward-only; use reviewed recovery.');
    }
};
