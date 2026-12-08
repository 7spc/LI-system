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
-- The caller must be the MFA-enforcing HTTP boundary. It may not grant
-- itself a role or select private evidence. Mode -> user -> role -> case.
CREATE FUNCTION lab_registration.fence_laboratory_reviewer(actor text, version bigint, epoch bigint)
RETURNS void LANGUAGE plpgsql SET search_path = pg_catalog AS $$
BEGIN
    PERFORM 1 FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' AND s.epoch = fence_laboratory_reviewer.epoch FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Laboratory review unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM 1 FROM public.users u WHERE u.id = actor::char(26) AND u.id::text = actor
        AND u.status = 'active' AND u.security_version = version AND u.email_verified_at IS NOT NULL
        AND u.mfa_secret IS NOT NULL AND u.mfa_confirmed_at IS NOT NULL FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Laboratory review unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM 1 FROM public.platform_role_assignments r
        WHERE r.user_id = actor::char(26) AND r.role_key = 'super_admin' AND r.revoked_at IS NULL FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Laboratory review unavailable' USING ERRCODE = '42501';
    END IF;
END;
$$;

CREATE FUNCTION lab_registration.read_laboratory_approval(
    actor text, version bigint, epoch bigint, target text, audit_id text
) RETURNS TABLE (review_revision bigint, evidence_complete boolean, duplicate_held boolean, needs_invalidation boolean)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
    PERFORM lab_registration.fence_laboratory_reviewer(actor, version, epoch);
    INSERT INTO public.audit_events (id, actor_id, event)
        VALUES (audit_id::lab_registration.ref, actor::char(26), 'registration.approval_candidate.viewed');
    RETURN QUERY
        SELECT e.revision, e.evidence_complete, e.duplicate_state = 'held',
            COALESCE(d.event = 'approved', false)
        FROM lab_registration.current_review_evidence e
        LEFT JOIN lab_registration.current_decisions d ON d.application_id = e.application_id
        WHERE e.application_id = target::lab_registration.ref AND e.state = 'submitted'
            AND NOT (COALESCE(d.event = 'approved', false)
                AND d.evidence_revision IS NOT DISTINCT FROM e.revision AND e.evidence_complete);
END;
$$;

CREATE FUNCTION lab_registration.approve_laboratory_application(
    actor text, version bigint, epoch bigint, target text, expected_review bigint,
    selected_tier text, selected_term text, op text
) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
DECLARE
    next_decision bigint;
    prior_event text;
BEGIN
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Laboratory review requires read committed isolation' USING ERRCODE = '25000';
    END IF;
    PERFORM lab_registration.fence_laboratory_reviewer(actor, version, epoch);
    PERFORM 1 FROM lab_registration.approval_cases c
        WHERE c.application_id = target::lab_registration.ref FOR UPDATE;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    PERFORM 1 FROM lab_registration.current_review_evidence e
        WHERE e.application_id = target::lab_registration.ref AND e.revision = expected_review AND e.evidence_complete;
    IF NOT FOUND THEN
        RETURN false;
    END IF;
    SELECT d.revision + 1, d.event INTO next_decision, prior_event
        FROM lab_registration.current_decisions d WHERE d.application_id = target::lab_registration.ref;
    IF prior_event = 'approved' THEN
        RETURN false;
    END IF;
    -- Immutable decision includes reviewer and timestamp; no activation side effects.
    INSERT INTO lab_registration.approval_decisions
        (application_id, revision, evidence_revision, operation_id, reviewer_id, event, tier, term)
    VALUES (target::lab_registration.ref, COALESCE(next_decision, 1), expected_review,
        op::lab_registration.ref, upper(actor)::lab_registration.ref, 'approved', selected_tier, selected_term);
    RETURN true;
END;
$$;

REVOKE ALL ON FUNCTION lab_registration.fence_laboratory_reviewer(text, bigint, bigint) FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.read_laboratory_approval(text, bigint, bigint, text, text) FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.approve_laboratory_application(text, bigint, bigint, text, bigint, text, text, text) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP FUNCTION lab_registration.approve_laboratory_application(text, bigint, bigint, text, bigint, text, text, text);
DROP FUNCTION lab_registration.read_laboratory_approval(text, bigint, bigint, text, text);
DROP FUNCTION lab_registration.fence_laboratory_reviewer(text, bigint, bigint);
SQL);
    }
};
