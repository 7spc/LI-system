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

        // Inactive storage only. A recorded decision is not authorization
        // to reset MFA. No executable recovery transition is provided.
        DB::unprepared(<<<'SQL'
CREATE TABLE mfa_recovery_cases (
    id char(26) PRIMARY KEY,
    target_user_id char(26) NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    realm varchar(16) NOT NULL CHECK (realm IN ('organization', 'platform')),
    security_version bigint NOT NULL CHECK (security_version > 0),
    recovery_generation bigint NOT NULL CHECK (recovery_generation > 0),
    created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    expires_at timestamptz NOT NULL,
    CHECK (expires_at > created_at)
);
CREATE INDEX mfa_recovery_case_target_idx ON mfa_recovery_cases (target_user_id, created_at, id);

CREATE TABLE mfa_recovery_decisions (
    case_id char(26) NOT NULL REFERENCES mfa_recovery_cases(id) ON DELETE RESTRICT,
    decision varchar(16) NOT NULL CHECK (decision IN ('verified', 'approved', 'rejected')),
    actor_user_id char(26) NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    actor_security_version bigint NOT NULL CHECK (actor_security_version > 0),
    actor_recovery_generation bigint NOT NULL CHECK (actor_recovery_generation > 0),
    decided_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    PRIMARY KEY (case_id, decision)
);
REVOKE ALL ON mfa_recovery_cases, mfa_recovery_decisions FROM PUBLIC;

CREATE FUNCTION reject_mfa_recovery_history_mutation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    RAISE EXCEPTION 'MFA recovery history is append-only';
END;
$$;
CREATE TRIGGER mfa_recovery_cases_immutable
BEFORE UPDATE OR DELETE ON mfa_recovery_cases
FOR EACH ROW EXECUTE FUNCTION reject_mfa_recovery_history_mutation();
CREATE TRIGGER mfa_recovery_decisions_immutable
BEFORE UPDATE OR DELETE ON mfa_recovery_decisions
FOR EACH ROW EXECUTE FUNCTION reject_mfa_recovery_history_mutation();
CREATE TRIGGER mfa_recovery_cases_no_truncate
BEFORE TRUNCATE ON mfa_recovery_cases
FOR EACH STATEMENT EXECUTE FUNCTION reject_mfa_recovery_history_mutation();
CREATE TRIGGER mfa_recovery_decisions_no_truncate
BEFORE TRUNCATE ON mfa_recovery_decisions
FOR EACH STATEMENT EXECUTE FUNCTION reject_mfa_recovery_history_mutation();

CREATE FUNCTION guard_mfa_recovery_decision() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
DECLARE
    recovery_case public.mfa_recovery_cases%ROWTYPE;
    verifier_id char(26);
BEGIN
    -- Serialize all decision appends for the same immutable case.
    SELECT * INTO recovery_case FROM public.mfa_recovery_cases
        WHERE id = NEW.case_id FOR UPDATE;
    IF NOT FOUND OR recovery_case.expires_at <= clock_timestamp()
        OR recovery_case.target_user_id = NEW.actor_user_id THEN
        RAISE EXCEPTION 'MFA recovery decision unavailable';
    END IF;
    IF EXISTS (SELECT 1 FROM public.mfa_recovery_decisions
        WHERE case_id = NEW.case_id AND decision IN ('approved', 'rejected')) THEN
        RAISE EXCEPTION 'MFA recovery case is terminal';
    END IF;
    SELECT actor_user_id INTO verifier_id FROM public.mfa_recovery_decisions
        WHERE case_id = NEW.case_id AND decision = 'verified';
    IF NEW.decision = 'approved' AND (verifier_id IS NULL OR verifier_id = NEW.actor_user_id) THEN
        RAISE EXCEPTION 'Independent verification must precede approval';
    END IF;
    IF NEW.decision = 'verified' AND verifier_id IS NOT NULL THEN
        RAISE EXCEPTION 'MFA recovery verification already recorded';
    END IF;
    -- Database time, not a caller-supplied decision timestamp.
    NEW.decided_at := clock_timestamp();
    RETURN NEW;
END;
$$;
CREATE TRIGGER mfa_recovery_decision_guard
BEFORE INSERT ON mfa_recovery_decisions
FOR EACH ROW EXECUTE FUNCTION guard_mfa_recovery_decision();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('MFA recovery case storage is forward-only; retain decision history.');
    }
};
