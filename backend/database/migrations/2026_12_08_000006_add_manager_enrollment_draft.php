<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.new_manager_enrollment_drafts (
    application_id lab_registration.ref NOT NULL,
    approval_revision bigint NOT NULL,
    password_hash text NOT NULL CHECK (length(password_hash) BETWEEN 32 AND 255 AND password_hash LIKE '$argon2id$%'),
    mfa_ciphertext text NOT NULL CHECK (length(mfa_ciphertext) BETWEEN 32 AND 2048),
    mfa_last_step bigint NOT NULL CHECK (mfa_last_step > 0),
    enrolled_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, approval_revision),
    FOREIGN KEY (application_id, approval_revision)
      REFERENCES lab_registration.new_manager_setup_receipts (application_id, approval_revision)
);

-- Grants are deliberately absent outside a disposable verification database.
-- A read passes all four optional fields as NULL and cannot write a draft.
CREATE FUNCTION lab_registration.check_or_stage_new_manager_enrollment(
    continuation_hash text, credential_hash text, factor_ciphertext text, verified_step bigint, audit_id lab_registration.ref
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    generation bigint;
    target lab_registration.ref;
    expected_approval bigint;
    stamped timestamptz;
    read_only boolean := credential_hash IS NULL AND factor_ciphertext IS NULL AND verified_step IS NULL AND audit_id IS NULL;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Manager enrollment requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    IF continuation_hash IS NULL OR continuation_hash COLLATE "C" !~ '^[a-f0-9]{64}$'
        OR (NOT read_only AND (credential_hash IS NULL OR factor_ciphertext IS NULL OR verified_step IS NULL OR audit_id IS NULL))
    THEN
        RETURN false;
    END IF;
    SELECT s.epoch INTO generation FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' FOR SHARE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    SELECT r.application_id, r.approval_revision INTO target, expected_approval
        FROM lab_registration.new_manager_setup_receipts r
        WHERE r.continuation_digest = continuation_hash AND r.login_epoch = generation;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target AND c.existing_manager_id IS NULL FOR UPDATE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;

    stamped := clock_timestamp();
    PERFORM 1 FROM lab_registration.manager_setup_tickets t
        JOIN lab_registration.current_reviewed_approvals a
          ON a.application_id = t.application_id AND a.approval_revision = t.approval_revision
        JOIN lab_registration.licence_review_claims l
          ON l.application_id = a.application_id AND l.evidence_revision = a.evidence_revision
        JOIN lab_registration.review_evidence e
          ON e.application_id = a.application_id AND e.revision = a.evidence_revision
        JOIN lab_registration.initial_email_challenges ch
          ON ch.challenge_id = e.email_verification_ref AND ch.application_id = e.application_id
        WHERE t.application_id = target AND t.approval_revision = expected_approval AND t.existing_manager_id IS NULL
          AND t.recipient_challenge = ch.challenge_id AND ch.confirmed_at IS NOT NULL
          AND stamped >= t.issued_at AND stamped < t.expires_at;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    IF read_only THEN
        RETURN NOT EXISTS (SELECT 1 FROM lab_registration.new_manager_enrollment_drafts d
            WHERE d.application_id = target AND d.approval_revision = expected_approval);
    END IF;

    -- Recency is checked again at commit time, not taken from the browser.
    IF abs(verified_step::numeric - floor(extract(epoch FROM stamped) / 30)) > 1 THEN
        RETURN false;
    END IF;
    INSERT INTO lab_registration.new_manager_enrollment_drafts
        (application_id, approval_revision, password_hash, mfa_ciphertext, mfa_last_step, enrolled_at)
    VALUES (target, expected_approval, credential_hash, factor_ciphertext, verified_step, stamped)
    ON CONFLICT (application_id, approval_revision) DO NOTHING;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    INSERT INTO public.audit_events (id, event, target_id)
        VALUES (audit_id, 'registration.manager_setup.enrollment_verified', target);
    RETURN true;
END;
$$;

REVOKE ALL ON lab_registration.new_manager_enrollment_drafts FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.check_or_stage_new_manager_enrollment(text, text, text, bigint, lab_registration.ref) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Manager enrollment evidence is forward-only; use reviewed recovery.');
    }
};
