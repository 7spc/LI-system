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
ALTER TABLE recovery_requests
    ADD COLUMN phase varchar(8) NOT NULL DEFAULT 'queued' CHECK (phase IN ('queued', 'ready')),
    ADD COLUMN lease_id uuid,
    ADD COLUMN lease_until timestamp,
    ADD CONSTRAINT legacy_recovery_lease_pair CHECK ((lease_id IS NULL) = (lease_until IS NULL)),
    ADD CONSTRAINT legacy_recovery_queued_lease CHECK (phase = 'ready' OR lease_id IS NULL);
CREATE INDEX legacy_recovery_delivery_idx ON recovery_requests (phase, available_at, id);
CREATE INDEX legacy_recovery_age_idx ON recovery_requests (created_at, id);
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Legacy recovery queue hardening is forward-only.');
    }
};
