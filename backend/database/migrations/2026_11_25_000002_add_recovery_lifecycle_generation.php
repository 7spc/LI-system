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
ALTER TABLE users ADD COLUMN recovery_generation bigint NOT NULL DEFAULT 1 CHECK (recovery_generation > 0);
ALTER TABLE scoped_recovery_tokens ADD COLUMN recovery_generation bigint NOT NULL DEFAULT 1 CHECK (recovery_generation > 0);

CREATE FUNCTION bump_user_recovery_generation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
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
CREATE TRIGGER user_recovery_generation
BEFORE UPDATE ON users
FOR EACH ROW EXECUTE FUNCTION bump_user_recovery_generation();

CREATE FUNCTION bump_platform_recovery_generation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.role_key IS DISTINCT FROM OLD.role_key THEN
            RAISE EXCEPTION 'Platform assignment identity and role are immutable';
        END IF;
        IF NEW.revoked_at IS NOT DISTINCT FROM OLD.revoked_at THEN
            RETURN NEW;
        END IF;
    END IF;
    IF TG_OP = 'DELETE' THEN
        UPDATE public.users SET recovery_generation = recovery_generation + 1 WHERE id = OLD.user_id;
        RETURN OLD;
    END IF;
    UPDATE public.users SET recovery_generation = recovery_generation + 1 WHERE id = NEW.user_id;
    RETURN NEW;
END;
$$;
CREATE TRIGGER platform_recovery_generation
BEFORE INSERT OR UPDATE OR DELETE ON platform_role_assignments
FOR EACH ROW EXECUTE FUNCTION bump_platform_recovery_generation();

-- No existing scoped token may survive introduction of the binding.
UPDATE users SET recovery_generation = recovery_generation + 1
WHERE EXISTS (SELECT 1 FROM scoped_recovery_tokens t WHERE t.user_id = users.id);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Recovery lifecycle migration is forward-only; use a reviewed recovery plan.');
    }
};
