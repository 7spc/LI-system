<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!app()->environment('testing') || DB::connection()->getDatabaseName() !== 'li_browser_pilot_test') {
            throw new RuntimeException('Local LIS database required.');
        }
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
 IF current_database()<>'li_browser_pilot_test' OR current_user<>'fixture_admin' THEN RAISE EXCEPTION 'Local only'; END IF;
END $$;
ALTER TABLE laboratory_workspace.demo_prices ADD COLUMN specimen_types jsonb
 CHECK (specimen_types IS NULL OR (jsonb_typeof(specimen_types)='array' AND jsonb_array_length(specimen_types)>0));
GRANT INSERT(specimen_types) ON laboratory_workspace.demo_prices TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
