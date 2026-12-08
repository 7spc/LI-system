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
CREATE FUNCTION lab_registration.read_review_queue(
    actor_id text, actor_version bigint, login_epoch bigint, after_id text, event_id text
) RETURNS TABLE (
    application_id text, governorate text, district text, subdistrict text, duplicate_held boolean
)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
    -- The caller is the trusted Laravel boundary for session and MFA. A
    -- database re-check fences role, credential and login-policy changes.
    PERFORM 1 FROM public.web_login_mode_state s
        WHERE s.id = 1 AND s.mode = 'separated' AND s.epoch = login_epoch FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration queue unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM 1 FROM public.users u WHERE u.id = actor_id::char(26)
        AND actor_id = u.id::text AND u.status = 'active' AND u.security_version = actor_version
        AND u.email_verified_at IS NOT NULL AND u.mfa_confirmed_at IS NOT NULL AND u.mfa_secret IS NOT NULL
        FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration queue unavailable' USING ERRCODE = '42501';
    END IF;
    PERFORM 1 FROM public.platform_role_assignments r WHERE r.user_id = actor_id::char(26)
        AND r.role_key = 'super_admin' AND r.revoked_at IS NULL FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration queue unavailable' USING ERRCODE = '42501';
    END IF;

    INSERT INTO public.audit_events (id, actor_id, event)
        VALUES (event_id::lab_registration.ref, actor_id::char(26), 'registration.review_queue.viewed');
    RETURN QUERY
        SELECT e.application_id::text, g.name_ar::text, d.name_ar::text, s.name_ar::text,
            e.duplicate_state = 'held'
        FROM lab_registration.current_review_evidence e
        JOIN public.governorates g ON g.id = e.governorate_id
        JOIN public.districts d ON d.id = e.district_id AND d.governorate_id = g.id
        JOIN public.subdistricts s ON s.id = e.subdistrict_id AND s.district_id = d.id
        WHERE (after_id IS NULL OR e.application_id > after_id::lab_registration.ref)
            AND e.state = 'submitted'
            AND NOT EXISTS (
                SELECT 1 FROM lab_registration.current_reviewed_approvals a
                    WHERE a.application_id = e.application_id
            )
        ORDER BY e.application_id LIMIT 51;
END;
$$;
REVOKE ALL ON FUNCTION lab_registration.read_review_queue(text, bigint, bigint, text, text) FROM PUBLIC;
-- No grant to li_app or any other role. Not installed by the runtime grant bundle.
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION lab_registration.read_review_queue(text, bigint, bigint, text, text)');
    }
};
