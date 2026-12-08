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
CREATE TABLE lab_registration.manager_setup_tickets (
    application_id lab_registration.ref NOT NULL,
    approval_revision bigint NOT NULL,
    proof_digest text NOT NULL UNIQUE CHECK (proof_digest COLLATE "C" ~ '^[a-f0-9]{64}$'),
    recipient_challenge lab_registration.ref,
    existing_manager_id lab_registration.ref,
    issued_at timestamptz NOT NULL,
    expires_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, approval_revision),
    FOREIGN KEY (application_id, approval_revision)
        REFERENCES lab_registration.approval_decisions (application_id, revision),
    FOREIGN KEY (recipient_challenge) REFERENCES lab_registration.initial_email_challenges (challenge_id),
    CHECK ((recipient_challenge IS NULL) <> (existing_manager_id IS NULL)),
    CHECK (expires_at = issued_at + interval '15 minutes')
);

CREATE TRIGGER manager_setup_ticket_immutable BEFORE UPDATE OR DELETE
    ON lab_registration.manager_setup_tickets FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER manager_setup_ticket_no_truncate BEFORE TRUNCATE
    ON lab_registration.manager_setup_tickets FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE FUNCTION lab_registration.prepare_manager_setup_ticket(target text, expected_approval bigint, digest text)
RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    intended_manager lab_registration.ref;
    verified_recipient lab_registration.ref;
    expected_evidence bigint;
    issued timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Manager setup issuance requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    IF digest IS NULL OR digest COLLATE "C" !~ '^[a-f0-9]{64}$' THEN
        RETURN false;
    END IF;
    PERFORM 1 FROM public.web_login_mode_state s WHERE s.id = 1 AND s.mode = 'separated' FOR SHARE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    SELECT c.existing_manager_id INTO intended_manager FROM lab_registration.approval_cases c
        WHERE c.application_id = target::lab_registration.ref FOR UPDATE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    SELECT a.evidence_revision INTO expected_evidence
        FROM lab_registration.current_reviewed_approvals a
        JOIN lab_registration.licence_review_claims c
          ON c.application_id = a.application_id AND c.evidence_revision = a.evidence_revision
        WHERE a.application_id = target::lab_registration.ref AND a.approval_revision = expected_approval;
    IF NOT FOUND THEN
        RETURN false;
    END IF;

    IF intended_manager IS NULL THEN
        -- A new-manager ticket is bound to the exact confirmed address proof
        -- on the reviewed revision, not an email supplied by the issuer.
        SELECT ch.challenge_id INTO verified_recipient
            FROM lab_registration.initial_email_challenges ch
            JOIN lab_registration.initial_email_recipients r ON r.application_id = ch.application_id
            JOIN lab_registration.review_evidence e ON e.application_id = ch.application_id
                AND e.revision = expected_evidence AND e.email_verification_ref = ch.challenge_id
                AND e.governorate_id = ch.governorate_id AND e.district_id = ch.district_id
                AND e.subdistrict_id = ch.subdistrict_id
            WHERE ch.application_id = target::lab_registration.ref AND ch.confirmed_at IS NOT NULL;
        IF NOT FOUND THEN
            RETURN false;
        END IF;
    END IF;

    issued := clock_timestamp();
    INSERT INTO lab_registration.manager_setup_tickets
        (application_id, approval_revision, proof_digest, recipient_challenge, existing_manager_id, issued_at, expires_at)
    VALUES (target::lab_registration.ref, expected_approval, digest, verified_recipient, intended_manager, issued,
        issued + interval '15 minutes')
    ON CONFLICT (application_id, approval_revision) DO NOTHING;
    RETURN FOUND;
END;
$$;

REVOKE ALL ON lab_registration.manager_setup_tickets FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.prepare_manager_setup_ticket(text, bigint, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Manager setup evidence is forward-only; use reviewed recovery.');
    }
};
