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

        // Inactive IAM storage only. No runtime grants or legacy token backfill.
        DB::unprepared(<<<'SQL'
CREATE TABLE scoped_recovery_tokens (
    user_id char(26) NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    realm varchar(16) NOT NULL CHECK (realm IN ('organization', 'platform')),
    security_version bigint NOT NULL CHECK (security_version > 0),
    token_hash varchar(255) NOT NULL CHECK (length(token_hash) > 0),
    issued_at timestamptz NOT NULL,
    expires_at timestamptz NOT NULL,
    PRIMARY KEY (user_id, realm),
    CHECK (expires_at > issued_at AND expires_at <= issued_at + interval '30 minutes')
);
CREATE INDEX scoped_recovery_expiry_idx ON scoped_recovery_tokens (expires_at);
REVOKE ALL ON scoped_recovery_tokens FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Scoped recovery migration is forward-only; use a reviewed recovery plan.');
    }
};
