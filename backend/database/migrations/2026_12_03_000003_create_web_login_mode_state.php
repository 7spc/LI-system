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
CREATE TABLE web_login_mode_state (
    id smallint PRIMARY KEY CHECK (id = 1),
    mode varchar(16) NOT NULL CHECK (mode IN ('legacy', 'separated')),
    epoch bigint NOT NULL CHECK (epoch > 0)
);
INSERT INTO web_login_mode_state (id, mode, epoch) VALUES (1, 'legacy', 1);
REVOKE ALL ON web_login_mode_state FROM PUBLIC;

CREATE FUNCTION guard_web_login_mode_state() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
BEGIN
    IF TG_OP <> 'UPDATE' THEN
        RAISE EXCEPTION 'Web login mode state must be retained';
    END IF;
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.mode IS NOT DISTINCT FROM OLD.mode
        OR NEW.epoch IS DISTINCT FROM OLD.epoch + 1 THEN
        RAISE EXCEPTION 'Invalid web login mode transition';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER web_login_mode_transition_guard
BEFORE UPDATE OR DELETE ON web_login_mode_state
FOR EACH ROW EXECUTE FUNCTION guard_web_login_mode_state();
CREATE TRIGGER web_login_mode_no_truncate
BEFORE TRUNCATE ON web_login_mode_state
FOR EACH STATEMENT EXECUTE FUNCTION guard_web_login_mode_state();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Web login mode state is forward-only; use reviewed recovery.');
    }
};
