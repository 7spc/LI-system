<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Private staging area. Only the isolated verification harness grants access.
CREATE TABLE lab_registration.web_intakes (
    request_id lab_registration.ref PRIMARY KEY,
    email_tag text NOT NULL UNIQUE CHECK (email_tag ~ '^[0-9a-f]{64}$'),
    laboratory_name varchar(80) NOT NULL CHECK (length(trim(laboratory_name)) BETWEEN 3 AND 80),
    sealed_contact text NOT NULL CHECK (octet_length(sealed_contact) BETWEEN 32 AND 4096),
    submitted_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    application_id lab_registration.ref UNIQUE REFERENCES lab_registration.approval_cases(application_id)
);
CREATE INDEX pending_web_intakes_idx ON lab_registration.web_intakes (submitted_at, request_id)
    WHERE application_id IS NULL;

CREATE TABLE lab_registration.application_rejections (
    application_id lab_registration.ref PRIMARY KEY REFERENCES lab_registration.approval_cases(application_id),
    review_revision bigint NOT NULL,
    reviewer_id lab_registration.ref NOT NULL,
    reason text NOT NULL CHECK (reason IN ('licence','authority','duplicate','incomplete')),
    rejected_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    FOREIGN KEY (application_id, review_revision) REFERENCES lab_registration.review_evidence(application_id, revision)
);
CREATE TRIGGER rejection_immutable BEFORE UPDATE OR DELETE ON lab_registration.application_rejections
    FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER rejection_no_truncate BEFORE TRUNCATE ON lab_registration.application_rejections
    FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
REVOKE ALL ON lab_registration.web_intakes, lab_registration.application_rejections FROM PUBLIC;

-- Use the same audit and authorization boundary as the existing review reader.
CREATE FUNCTION lab_registration.web_review(actor text, version bigint, epoch bigint, target text, audit_id text)
RETURNS TABLE (review_revision bigint, evidence_complete boolean, duplicate_held boolean,
               needs_invalidation boolean, laboratory_name varchar)
LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS $$
    SELECT review.*, intake.laboratory_name
    FROM lab_registration.read_laboratory_approval(actor, version, epoch, target, audit_id) AS review
    LEFT JOIN lab_registration.web_intakes intake ON intake.application_id = target::lab_registration.ref
$$;
REVOKE ALL ON FUNCTION lab_registration.web_review(text, bigint, bigint, text, text) FROM PUBLIC;

-- Serialize with attest/approve. Close the evidence stream, recording a separate
-- immutable operator decision so a rejection is distinguishable from withdrawal.
CREATE FUNCTION lab_registration.reject_application(
    actor text, version bigint, epoch bigint, target text, expected_review bigint, reason_code text, audit_id text
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    previous lab_registration.review_evidence%ROWTYPE;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed'
        OR reason_code IS NULL OR reason_code NOT IN ('licence','authority','duplicate','incomplete')
    THEN RETURN false; END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor, version, epoch);
    PERFORM 1 FROM lab_registration.approval_cases c WHERE c.application_id = target::lab_registration.ref FOR UPDATE;
    IF NOT FOUND OR EXISTS (SELECT 1 FROM lab_registration.approval_decisions d WHERE d.application_id = target)
       OR NOT EXISTS (SELECT 1 FROM lab_registration.web_intakes w WHERE w.application_id = target)
    THEN RETURN false; END IF;
    SELECT e.* INTO previous FROM lab_registration.review_evidence e
        WHERE e.application_id = target ORDER BY e.revision DESC LIMIT 1;
    IF NOT FOUND OR previous.state <> 'submitted' OR previous.revision IS DISTINCT FROM expected_review
    THEN RETURN false; END IF;
    INSERT INTO lab_registration.application_rejections (application_id, review_revision, reviewer_id, reason)
        VALUES (previous.application_id, previous.revision, upper(actor)::lab_registration.ref, reason_code);
    INSERT INTO lab_registration.review_evidence (
        application_id, revision, state, governorate_id, district_id, subdistrict_id, email_verification_ref,
        licence_check_ref, authority_check_ref, duplicate_state, duplicate_check_ref, reviewer_id
    ) VALUES (previous.application_id, previous.revision + 1, 'withdrawn', previous.governorate_id,
        previous.district_id, previous.subdistrict_id, previous.email_verification_ref, previous.licence_check_ref,
        previous.authority_check_ref, previous.duplicate_state, previous.duplicate_check_ref, previous.reviewer_id);
    INSERT INTO public.audit_events(id, actor_id, event, target_id)
        VALUES (audit_id::lab_registration.ref, actor::char(26), 'registration.application.rejected', previous.application_id);
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION lab_registration.reject_application(text, bigint, bigint, text, bigint, text, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        // Disable the pilot and preserve the decision history on rollback.
        throw new RuntimeException('Preserve intake and approval evidence. Roll back by disabling the pilot.');
    }
};
