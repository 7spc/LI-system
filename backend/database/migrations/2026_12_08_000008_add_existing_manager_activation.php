<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Both paths share the same application/tenant uniqueness boundary. Keep
-- the original draft foreign key for the new-manager path.
DO $migration$
DECLARE draft_fk name;
BEGIN
    SELECT conname INTO STRICT draft_fk FROM pg_catalog.pg_constraint
    WHERE contype = 'f' AND conrelid = 'lab_registration.manager_activation_receipts'::regclass
      AND confrelid = 'lab_registration.new_manager_enrollment_drafts'::regclass;
    EXECUTE format('ALTER TABLE lab_registration.manager_activation_receipts DROP CONSTRAINT %I', draft_fk);
END
$migration$;
ALTER TABLE lab_registration.manager_activation_receipts
    ADD COLUMN activation_path text NOT NULL DEFAULT 'new' CHECK (activation_path IN ('new', 'existing')),
    ADD COLUMN enrollment_revision bigint GENERATED ALWAYS AS
        (CASE WHEN activation_path = 'new' THEN approval_revision ELSE NULL END) STORED,
    ADD CONSTRAINT activation_ticket_fk FOREIGN KEY (application_id, approval_revision)
        REFERENCES lab_registration.manager_setup_tickets(application_id, approval_revision),
    ADD CONSTRAINT activation_draft_fk FOREIGN KEY (application_id, enrollment_revision)
        REFERENCES lab_registration.new_manager_enrollment_drafts(application_id, approval_revision);

CREATE FUNCTION lab_registration.lock_existing_manager_activation(proof text, actor text, mode_epoch bigint)
RETURNS TABLE (case_ref text, approval_rev bigint, target_id text, first_id text, reviewer text, plan_tier text, plan_term text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    target lab_registration.ref;
    stamped timestamptz;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Manager activation requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    IF proof IS NULL OR proof COLLATE "C" !~ '^[a-f0-9]{64}$'
       OR actor IS NULL OR (actor <> lower(actor) AND actor <> upper(actor))
       OR upper(actor) COLLATE "C" !~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$' THEN RETURN; END IF;
    PERFORM 1 FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' AND s.epoch = mode_epoch FOR SHARE;
    IF NOT FOUND THEN RETURN; END IF;
    SELECT t.application_id INTO target FROM lab_registration.manager_setup_tickets t
        WHERE t.proof_digest = proof AND t.existing_manager_id = upper(actor)::lab_registration.ref
            AND t.recipient_challenge IS NULL;
    IF NOT FOUND THEN RETURN; END IF;
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target AND c.existing_manager_id = upper(actor)::lab_registration.ref
            AND c.first_organization_id IS NOT NULL FOR UPDATE;
    IF NOT FOUND THEN RETURN; END IF;
    stamped := clock_timestamp();

    RETURN QUERY SELECT c.application_id::text, a.approval_revision, lower(c.target_organization_id::text),
        lower(c.first_organization_id::text), lower(dec.reviewer_id::text), a.tier, a.term
    FROM lab_registration.approval_cases c
    JOIN lab_registration.current_reviewed_approvals a ON a.application_id = c.application_id
    JOIN lab_registration.approval_decisions dec ON dec.application_id = a.application_id AND dec.revision = a.approval_revision
    JOIN lab_registration.licence_review_claims l ON l.application_id = a.application_id AND l.evidence_revision = a.evidence_revision
    JOIN lab_registration.manager_setup_tickets t ON t.application_id = a.application_id AND t.approval_revision = a.approval_revision
    WHERE c.application_id = target AND t.proof_digest = proof AND t.existing_manager_id = c.existing_manager_id
      AND t.recipient_challenge IS NULL AND stamped >= t.issued_at AND stamped < t.expires_at
      AND NOT EXISTS (SELECT 1 FROM public.platform_role_assignments p WHERE p.user_id = actor AND p.role_key = 'super_admin')
      -- Fail closed if old relations contain case-variant duplicate ULIDs.
      AND NOT EXISTS (SELECT 1 FROM public.users u
          WHERE u.id IN (lower(actor), upper(actor)) AND u.id <> actor)
      AND NOT EXISTS (SELECT 1 FROM lab_registration.manager_activation_receipts done WHERE done.application_id = c.application_id);
END;
$$;

CREATE FUNCTION lab_registration.record_existing_manager_activation(
    proof text, actor text, mode_epoch bigint, member text, verified_step bigint, audit_id lab_registration.ref
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    approved record;
    stamped timestamptz;
BEGIN
    SELECT * INTO approved FROM lab_registration.lock_existing_manager_activation(proof, actor, mode_epoch);
    IF NOT FOUND OR current_setting('li.organization_id', true) IS DISTINCT FROM approved.target_id THEN
        RETURN false;
    END IF;
    stamped := clock_timestamp();
    IF verified_step IS NULL OR abs(verified_step::numeric - floor(extract(epoch FROM stamped) / 30)) > 1
    THEN RETURN false; END IF;
    PERFORM 1 FROM public.organizations o
      JOIN public.organization_memberships m ON m.organization_id = o.id
      JOIN public.users u ON u.id = m.user_id
      JOIN public.role_assignments ra ON ra.organization_id = o.id AND ra.membership_id = m.id
      JOIN public.roles r ON r.organization_id = o.id AND r.id = ra.role_id
      JOIN public.organization_modules md ON md.organization_id = o.id
      WHERE o.id = approved.target_id AND o.status = 'active' AND o.type = 'laboratory'
        AND m.id = member AND m.user_id = actor AND m.status = 'active'
        AND u.status = 'active' AND u.mfa_last_step = verified_step AND u.mfa_confirmed_at IS NOT NULL
        AND u.email_verified_at IS NOT NULL AND r.key = 'organization_admin' AND ra.module_key = 'laboratory'
        AND ra.revoked_at IS NULL AND ra.branch_id IS NULL AND ra.granted_by_user_id = approved.reviewer
        AND md.module_key = 'laboratory' AND md.status = 'enabled';
    IF NOT FOUND THEN RETURN false; END IF;

    INSERT INTO lab_registration.manager_activation_receipts
        (application_id, approval_revision, organization_id, membership_id, manager_id, tier, term, started_at, activation_path)
      VALUES (approved.case_ref, approved.approval_rev, approved.target_id, member, actor, approved.plan_tier, approved.plan_term, stamped, 'existing');
    INSERT INTO public.audit_events(id, actor_id, organization_id, event, target_id)
      VALUES (audit_id, actor, approved.target_id, 'registration.manager_setup.existing_activated', approved.case_ref);
    RETURN true;
END;
$$;

REVOKE ALL ON FUNCTION lab_registration.lock_existing_manager_activation(text, text, bigint) FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.record_existing_manager_activation(text, text, bigint, text, bigint, lab_registration.ref) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Manager activation receipts are forward-only; use reviewed recovery.');
    }
};
