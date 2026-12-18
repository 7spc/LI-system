<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE SCHEMA platform_audit;
REVOKE ALL ON SCHEMA platform_audit FROM PUBLIC;

-- Nothing is seeded or granted by this migration. A role alone cannot
-- create, revive or extend an audit grant after a security transition.
CREATE TABLE platform_audit.reader_grants (
    actor_id char(26) NOT NULL REFERENCES public.users(id),
    actor_version bigint NOT NULL CHECK (actor_version > 0),
    login_epoch bigint NOT NULL CHECK (login_epoch > 0),
    granted_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    revoked_at timestamptz CHECK (revoked_at IS NULL OR revoked_at >= granted_at),
    PRIMARY KEY (actor_id, actor_version, login_epoch)
);
REVOKE ALL ON platform_audit.reader_grants FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve authorization history. Use reviewed forward recovery.');
    }
};
