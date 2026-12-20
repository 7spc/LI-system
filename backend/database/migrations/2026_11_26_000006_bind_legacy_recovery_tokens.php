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
-- Do not backfill unbound tokens: their historical identity is unknown.
ALTER TABLE password_reset_tokens
    ADD COLUMN user_id char(26) REFERENCES users(id) ON DELETE RESTRICT,
    ADD COLUMN security_version bigint,
    ADD COLUMN recovery_generation bigint,
    ADD CONSTRAINT legacy_recovery_binding CHECK (
        (user_id IS NULL AND security_version IS NULL AND recovery_generation IS NULL)
        OR (user_id IS NOT NULL AND security_version IS NOT NULL AND security_version > 0
            AND recovery_generation IS NOT NULL AND recovery_generation > 0)
    );

CREATE FUNCTION bind_legacy_recovery_token() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    -- Statement snapshot only: do not acquire a user lock after the broker's
    -- token delete. Redemption independently locks the user and verifies the
    -- bound generation; a concurrent identity change invalidates this row.
    SELECT u.id, u.security_version, u.recovery_generation
    INTO NEW.user_id, NEW.security_version, NEW.recovery_generation
    FROM public.users u
    WHERE u.email = NEW.email AND u.status = 'active' AND u.email_verified_at IS NOT NULL;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Legacy recovery identity not eligible';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER legacy_recovery_bind_insert
BEFORE INSERT ON password_reset_tokens
FOR EACH ROW EXECUTE FUNCTION bind_legacy_recovery_token();

-- A harmless column UPDATE privilege permits SELECT FOR UPDATE; reject
-- actual UPDATE statements. The broker must replace rows by delete/insert.
CREATE FUNCTION reject_legacy_recovery_update() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    RAISE EXCEPTION 'Legacy recovery tokens must be replaced, not updated';
END;
$$;
CREATE TRIGGER legacy_recovery_no_update
BEFORE UPDATE ON password_reset_tokens
FOR EACH ROW EXECUTE FUNCTION reject_legacy_recovery_update();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Legacy recovery binding is forward-only; do not restore unbound redemption.');
    }
};
