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
-- Private initial-submission boundary. A trusted future delivery adapter
-- must bind the digest to the intended recipient; no recipient data here.
CREATE TABLE lab_registration.initial_email_challenges (
    application_id lab_registration.ref PRIMARY KEY
        REFERENCES lab_registration.approval_cases (application_id),
    challenge_id lab_registration.ref NOT NULL UNIQUE,
    digest text UNIQUE CHECK (digest COLLATE "C" ~ '^[a-f0-9]{64}$'),
    governorate_id char(26) NOT NULL,
    district_id char(26) NOT NULL,
    subdistrict_id char(26) NOT NULL,
    issued_at timestamptz NOT NULL,
    expires_at timestamptz NOT NULL CHECK (expires_at > issued_at),
    confirmed_at timestamptz,
    CHECK ((digest IS NULL) = (confirmed_at IS NOT NULL)),
    CHECK (confirmed_at IS NULL OR (confirmed_at >= issued_at AND confirmed_at < expires_at)),
    FOREIGN KEY (governorate_id, district_id) REFERENCES public.districts (governorate_id, id),
    FOREIGN KEY (district_id, subdistrict_id) REFERENCES public.subdistricts (district_id, id)
);

CREATE FUNCTION lab_registration.confirm_initial_email(
    target lab_registration.ref, challenge lab_registration.ref, proof_digest text
) RETURNS boolean
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
DECLARE
    proof lab_registration.initial_email_challenges%ROWTYPE;
    when_confirmed timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Registration confirmation requires read committed isolation' USING ERRCODE='25000';
    END IF;
    PERFORM 1 FROM lab_registration.approval_cases WHERE application_id = target FOR UPDATE;
    IF NOT FOUND OR EXISTS (SELECT 1 FROM lab_registration.review_evidence WHERE application_id = target) THEN
        RETURN false;
    END IF;
    SELECT c.* INTO proof FROM lab_registration.initial_email_challenges c
        WHERE c.application_id = target AND c.challenge_id = challenge FOR UPDATE;
    when_confirmed := clock_timestamp();
    IF NOT FOUND OR proof.digest IS NULL OR proof.digest IS DISTINCT FROM proof_digest
        OR when_confirmed < proof.issued_at OR when_confirmed >= proof.expires_at
    THEN
        RETURN false;
    END IF;

    UPDATE lab_registration.initial_email_challenges SET confirmed_at = when_confirmed, digest = NULL
        WHERE application_id = target;
    INSERT INTO lab_registration.review_evidence (
        application_id, revision, state, governorate_id, district_id, subdistrict_id,
        email_verification_ref, duplicate_state
    ) VALUES (
        target, 1, 'submitted', proof.governorate_id, proof.district_id, proof.subdistrict_id,
        proof.challenge_id, 'unchecked'
    );
    RETURN true;
END;
$$;
REVOKE ALL ON lab_registration.initial_email_challenges FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Registration evidence is forward-only; use reviewed recovery.');
    }
};
