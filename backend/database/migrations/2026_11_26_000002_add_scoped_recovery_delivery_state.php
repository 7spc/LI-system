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
ALTER TABLE scoped_recovery_requests
    ADD COLUMN phase varchar(8) NOT NULL DEFAULT 'queued' CHECK (phase IN ('queued', 'ready')),
    ADD COLUMN available_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN attempts integer NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    ADD COLUMN lease_id uuid,
    ADD COLUMN lease_until timestamptz,
    ADD CONSTRAINT scoped_recovery_lease_pair CHECK ((lease_id IS NULL) = (lease_until IS NULL)),
    ADD CONSTRAINT scoped_recovery_queued_state CHECK (phase = 'ready' OR (attempts = 0 AND lease_id IS NULL));
CREATE INDEX scoped_recovery_delivery_idx ON scoped_recovery_requests (phase, available_at, id);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Scoped recovery delivery migration is forward-only; use a reviewed recovery plan.');
    }
};
