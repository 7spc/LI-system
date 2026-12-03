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
CREATE TABLE recovery_mode_state (
    id smallint PRIMARY KEY CHECK (id = 1),
    mode varchar(16) NOT NULL CHECK (mode IN ('legacy', 'scoped')),
    epoch bigint NOT NULL CHECK (epoch > 0)
);
INSERT INTO recovery_mode_state (id, mode, epoch) VALUES (1, 'legacy', 1);
REVOKE ALL ON recovery_mode_state FROM PUBLIC;

CREATE FUNCTION guard_recovery_mode_state() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF TG_OP <> 'UPDATE' THEN
        RAISE EXCEPTION 'Recovery mode state must be retained';
    END IF;
    IF NEW.id <> OLD.id OR NEW.mode = OLD.mode OR NEW.epoch <> OLD.epoch + 1 THEN
        RAISE EXCEPTION 'Invalid recovery mode transition';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER recovery_mode_transition_guard
BEFORE UPDATE OR DELETE ON recovery_mode_state
FOR EACH ROW EXECUTE FUNCTION guard_recovery_mode_state();
CREATE TRIGGER recovery_mode_no_truncate
BEFORE TRUNCATE ON recovery_mode_state
FOR EACH STATEMENT EXECUTE FUNCTION guard_recovery_mode_state();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Recovery mode state is forward-only; use reviewed recovery.');
    }
};
