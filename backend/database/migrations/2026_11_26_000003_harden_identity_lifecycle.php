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
-- Preserve recovery-generation behavior; invalidate session/native snapshots
-- on every account status transition, including restoration.
CREATE OR REPLACE FUNCTION bump_user_recovery_generation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF NEW.security_version < OLD.security_version THEN
        RAISE EXCEPTION 'Security version cannot decrease';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status THEN
        NEW.security_version := GREATEST(NEW.security_version, OLD.security_version + 1);
    END IF;
    IF NEW.email IS DISTINCT FROM OLD.email
        OR NEW.email_verified_at IS DISTINCT FROM OLD.email_verified_at
        OR NEW.status IS DISTINCT FROM OLD.status
        OR NEW.password IS DISTINCT FROM OLD.password
        OR NEW.security_version IS DISTINCT FROM OLD.security_version THEN
        NEW.recovery_generation := OLD.recovery_generation + 1;
    ELSIF NEW.recovery_generation < OLD.recovery_generation THEN
        RAISE EXCEPTION 'Recovery generation cannot decrease';
    END IF;
    RETURN NEW;
END;
$$;

-- Keep platform role history: deleting a revoked row would make a former
-- platform identity look like an ordinary organization identity.
CREATE OR REPLACE FUNCTION bump_platform_recovery_generation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Platform assignment history must be retained; revoke instead';
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF NEW.id IS DISTINCT FROM OLD.id OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.role_key IS DISTINCT FROM OLD.role_key THEN
            RAISE EXCEPTION 'Platform assignment identity and role are immutable';
        END IF;
        IF NEW.revoked_at IS NOT DISTINCT FROM OLD.revoked_at THEN
            RETURN NEW;
        END IF;
    END IF;
    -- User update acquires the identity lock and its trigger advances
    -- recovery_generation as well; do not increment it a second time.
    UPDATE public.users SET security_version = security_version + 1 WHERE id = NEW.user_id;
    RETURN NEW;
END;
$$;

CREATE FUNCTION reject_platform_assignment_truncate() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    RAISE EXCEPTION 'Platform assignment history must be retained';
END;
$$;
CREATE TRIGGER platform_assignment_no_truncate
BEFORE TRUNCATE ON platform_role_assignments
FOR EACH STATEMENT EXECUTE FUNCTION reject_platform_assignment_truncate();

-- Invalidate existing snapshots for accounts with known platform history.
UPDATE users SET security_version = security_version + 1
WHERE EXISTS (SELECT 1 FROM platform_role_assignments p WHERE p.user_id = users.id);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Identity lifecycle hardening is forward-only; never decrease security versions.');
    }
};
