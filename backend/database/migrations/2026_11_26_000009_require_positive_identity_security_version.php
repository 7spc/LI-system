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

        // PostgreSQL does not implement unsigned bigint. Fail on inconsistent
        // historical rows rather than guessing a valid credential generation.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_security_version_positive CHECK (security_version > 0)');
    }

    public function down(): void
    {
        throw new RuntimeException('Identity security version constraint is forward-only.');
    }
};
