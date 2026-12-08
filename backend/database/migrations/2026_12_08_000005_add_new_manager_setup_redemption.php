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
CREATE TABLE lab_registration.new_manager_setup_receipts (
    application_id lab_registration.ref NOT NULL,
    approval_revision bigint NOT NULL,
    login_epoch bigint NOT NULL CHECK (login_epoch > 0),
    continuation_digest text NOT NULL UNIQUE CHECK (continuation_digest COLLATE "C" ~ '^[a-f0-9]{64}$'),
    redeemed_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, approval_revision),
    FOREIGN KEY (application_id, approval_revision)
        REFERENCES lab_registration.manager_setup_tickets (application_id, approval_revision)
);

CREATE TRIGGER new_manager_setup_receipt_immutable BEFORE UPDATE OR DELETE
    ON lab_registration.new_manager_setup_receipts FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER new_manager_setup_receipt_no_truncate BEFORE TRUNCATE
    ON lab_registration.new_manager_setup_receipts FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE FUNCTION lab_registration.redeem_new_manager_setup_ticket(
    target lab_registration.ref, recipient lab_registration.ref, proof_hash text,
    continuation_hash text, audit_id lab_registration.ref
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    generation bigint;
    redeemed timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Manager setup redemption requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    IF proof_hash IS NULL OR proof_hash COLLATE "C" !~ '^[a-f0-9]{64}$'
        OR continuation_hash IS NULL OR continuation_hash COLLATE "C" !~ '^[a-f0-9]{64}$'
    THEN
        RETURN false;
    END IF;
    SELECT s.epoch INTO generation FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' FOR SHARE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;

    -- A wrong proof cannot take a lock on an arbitrary case. Everything that
    -- might change is checked again after obtaining the canonical case lock.
    PERFORM 1 FROM lab_registration.manager_setup_tickets t
        WHERE t.proof_digest = proof_hash AND t.application_id = target
          AND t.recipient_challenge = recipient AND t.existing_manager_id IS NULL;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target AND c.existing_manager_id IS NULL FOR UPDATE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;

    redeemed := clock_timestamp();
    INSERT INTO lab_registration.new_manager_setup_receipts
        (application_id, approval_revision, login_epoch, continuation_digest, redeemed_at)
    SELECT t.application_id, t.approval_revision, generation, continuation_hash, redeemed
        FROM lab_registration.manager_setup_tickets t
        JOIN lab_registration.current_reviewed_approvals a
          ON a.application_id = t.application_id AND a.approval_revision = t.approval_revision
        JOIN lab_registration.licence_review_claims l
          ON l.application_id = a.application_id AND l.evidence_revision = a.evidence_revision
        JOIN lab_registration.review_evidence e
          ON e.application_id = a.application_id AND e.revision = a.evidence_revision
        JOIN lab_registration.initial_email_challenges ch
          ON ch.challenge_id = e.email_verification_ref AND ch.application_id = e.application_id
        WHERE t.application_id = target AND t.proof_digest = proof_hash AND t.recipient_challenge = recipient
          AND t.existing_manager_id IS NULL AND ch.challenge_id = recipient AND ch.confirmed_at IS NOT NULL
          AND redeemed >= t.issued_at AND redeemed < t.expires_at
    ON CONFLICT (application_id, approval_revision) DO NOTHING;
    IF NOT FOUND THEN
        RETURN false;
    END IF;

    INSERT INTO public.audit_events (id, event, target_id)
        VALUES (audit_id, 'registration.manager_setup.redeemed', target);
    RETURN true;
END;
$$;

REVOKE ALL ON lab_registration.new_manager_setup_receipts FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.redeem_new_manager_setup_ticket(
    lab_registration.ref, lab_registration.ref, text, text, lab_registration.ref
) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Manager setup redemptions are forward-only; use reviewed recovery.');
    }
};
