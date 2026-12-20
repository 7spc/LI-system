<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.manager_activation_receipts (
    application_id lab_registration.ref PRIMARY KEY,
    approval_revision bigint NOT NULL,
    organization_id char(26) NOT NULL UNIQUE REFERENCES public.organizations(id),
    membership_id char(26) NOT NULL,
    manager_id char(26) NOT NULL REFERENCES public.users(id),
    tier text NOT NULL CHECK (tier IN ('bronze', 'silver', 'gold', 'platinum', 'diamond')),
    term text NOT NULL CHECK (term IN ('monthly', 'yearly')),
    started_at timestamptz NOT NULL,
    FOREIGN KEY (application_id, approval_revision)
        REFERENCES lab_registration.new_manager_enrollment_drafts(application_id, approval_revision),
    FOREIGN KEY (organization_id, membership_id)
        REFERENCES public.organization_memberships(organization_id, id)
);
CREATE TRIGGER manager_activation_immutable BEFORE UPDATE OR DELETE
    ON lab_registration.manager_activation_receipts FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER manager_activation_no_truncate BEFORE TRUNCATE
    ON lab_registration.manager_activation_receipts FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE FUNCTION lab_registration.lock_new_manager_activation(proof text)
RETURNS TABLE (case_ref text, approval_rev bigint, target_id text, reviewer text, plan_tier text, plan_term text,
    sealed_recipient text, credential_hash text, factor_ciphertext text, enrollment_step bigint)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    generation bigint;
    target lab_registration.ref;
    expected_approval bigint;
    stamped timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Manager activation requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    IF proof IS NULL OR proof COLLATE "C" !~ '^[a-f0-9]{64}$' THEN RETURN; END IF;
    SELECT s.epoch INTO generation FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' FOR SHARE;
    IF NOT FOUND THEN RETURN; END IF;
    SELECT r.application_id, r.approval_revision INTO target, expected_approval
        FROM lab_registration.new_manager_setup_receipts r
        WHERE r.continuation_digest = proof AND r.login_epoch = generation;
    IF NOT FOUND THEN RETURN; END IF;
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target AND c.existing_manager_id IS NULL AND c.first_organization_id IS NULL FOR UPDATE;
    IF NOT FOUND THEN RETURN; END IF;
    stamped := clock_timestamp();

    RETURN QUERY SELECT c.application_id::text, a.approval_revision, lower(c.target_organization_id::text),
        lower(dec.reviewer_id::text), a.tier, a.term, recipient.encrypted_recipient,
        d.password_hash, d.mfa_ciphertext, d.mfa_last_step
    FROM lab_registration.approval_cases c
    JOIN lab_registration.current_reviewed_approvals a ON a.application_id = c.application_id
    JOIN lab_registration.approval_decisions dec ON dec.application_id = a.application_id AND dec.revision = a.approval_revision
    JOIN lab_registration.licence_review_claims l ON l.application_id = a.application_id AND l.evidence_revision = a.evidence_revision
    JOIN lab_registration.review_evidence e ON e.application_id = a.application_id AND e.revision = a.evidence_revision
    JOIN lab_registration.manager_setup_tickets t ON t.application_id = a.application_id AND t.approval_revision = a.approval_revision
    JOIN lab_registration.initial_email_challenges ch ON ch.application_id = c.application_id AND ch.challenge_id = t.recipient_challenge
    JOIN lab_registration.initial_email_recipients recipient ON recipient.application_id = ch.application_id
        AND recipient.governorate_id = ch.governorate_id AND recipient.district_id = ch.district_id
        AND recipient.subdistrict_id = ch.subdistrict_id
    JOIN lab_registration.new_manager_enrollment_drafts d ON d.application_id = a.application_id AND d.approval_revision = a.approval_revision
    WHERE c.application_id = target AND a.approval_revision = expected_approval
      AND ch.confirmed_at IS NOT NULL AND e.email_verification_ref = ch.challenge_id
      AND stamped >= t.issued_at AND stamped < t.expires_at
      AND NOT EXISTS (SELECT 1 FROM lab_registration.manager_activation_receipts done WHERE done.application_id = c.application_id);
END;
$$;

CREATE FUNCTION lab_registration.record_new_manager_activation(
    proof text, member text, actor text, verified_step bigint, audit_id lab_registration.ref
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    approved record;
    stamped timestamptz;
BEGIN
    SELECT * INTO approved FROM lab_registration.lock_new_manager_activation(proof);
    IF NOT FOUND OR current_setting('li.organization_id', true) IS DISTINCT FROM approved.target_id THEN
        RETURN false;
    END IF;
    stamped := clock_timestamp();
    IF verified_step IS NULL OR verified_step <= approved.enrollment_step
       OR abs(verified_step::numeric - floor(extract(epoch FROM stamped) / 30)) > 1
    THEN RETURN false; END IF;

    -- The security-definer owner uses ordinary tenant RLS, and it cannot grant
    -- a role or change an account. The actual authentication app writes those
    -- rows under this same connection and transaction.
    PERFORM 1 FROM public.organizations o
      JOIN public.organization_memberships m ON m.organization_id = o.id
      JOIN public.users u ON u.id = m.user_id
      JOIN public.role_assignments ra ON ra.organization_id = o.id AND ra.membership_id = m.id
      JOIN public.roles r ON r.organization_id = o.id AND r.id = ra.role_id
      JOIN public.organization_modules md ON md.organization_id = o.id
      WHERE o.id = approved.target_id AND o.status = 'active' AND o.type = 'laboratory'
        AND m.id = member AND m.user_id = actor AND m.status = 'active'
        AND u.status = 'active' AND u.mfa_last_step = verified_step AND u.mfa_confirmed_at IS NOT NULL
        AND u.email_verified_at IS NOT NULL AND u.password = approved.credential_hash AND u.mfa_secret = approved.factor_ciphertext
        AND r.key = 'organization_admin' AND ra.module_key = 'laboratory' AND ra.revoked_at IS NULL
        AND ra.branch_id IS NULL AND ra.granted_by_user_id = approved.reviewer
        AND md.module_key = 'laboratory' AND md.status = 'enabled';
    IF NOT FOUND THEN RETURN false; END IF;

    INSERT INTO lab_registration.manager_activation_receipts
        (application_id, approval_revision, organization_id, membership_id, manager_id, tier, term, started_at)
      VALUES (approved.case_ref, approved.approval_rev, approved.target_id, member, actor, approved.plan_tier, approved.plan_term, stamped);
    INSERT INTO public.audit_events(id, actor_id, organization_id, event, target_id)
      VALUES (audit_id, actor, approved.target_id, 'registration.manager_setup.activated', approved.case_ref);
    RETURN true;
END;
$$;

REVOKE ALL ON lab_registration.manager_activation_receipts FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.lock_new_manager_activation(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.record_new_manager_activation(text, text, text, bigint, lab_registration.ref) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Activation receipts are forward-only; use reviewed recovery.');
    }
};
