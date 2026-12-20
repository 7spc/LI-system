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
CREATE TABLE scoped_recovery_requests (
    id char(26) PRIMARY KEY,
    encrypted_payload text NOT NULL CHECK (length(encrypted_payload) BETWEEN 1 AND 4096),
    created_at timestamptz NOT NULL,
    expires_at timestamptz NOT NULL,
    CHECK (expires_at > created_at AND expires_at <= created_at + interval '30 minutes')
);
CREATE INDEX scoped_recovery_request_expiry_idx ON scoped_recovery_requests (expires_at);
REVOKE ALL ON scoped_recovery_requests FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Scoped recovery request migration is forward-only; use a reviewed recovery plan.');
    }
};
