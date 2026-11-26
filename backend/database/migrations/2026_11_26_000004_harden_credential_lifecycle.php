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
-- Conservative invalidation: even a password hash rehash changes the version.
-- Normal TOTP step updates and consumption of a recovery code do not.
CREATE OR REPLACE FUNCTION bump_user_recovery_generation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF NEW.security_version < OLD.security_version THEN
        RAISE EXCEPTION 'Security version cannot decrease';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status
        OR NEW.email IS DISTINCT FROM OLD.email
        OR NEW.email_verified_at IS DISTINCT FROM OLD.email_verified_at
        OR NEW.password IS DISTINCT FROM OLD.password
        OR NEW.mfa_secret IS DISTINCT FROM OLD.mfa_secret
        OR NEW.mfa_confirmed_at IS DISTINCT FROM OLD.mfa_confirmed_at THEN
        NEW.security_version := GREATEST(NEW.security_version, OLD.security_version + 1);
    END IF;
    IF NEW.security_version IS DISTINCT FROM OLD.security_version THEN
        NEW.mfa_pending_secret := NULL;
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
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Credential lifecycle hardening is forward-only; never restore stale assurance.');
    }
};
