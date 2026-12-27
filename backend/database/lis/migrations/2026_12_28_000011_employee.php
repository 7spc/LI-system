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
ALTER TABLE laboratory_workspace.hr_events DROP CONSTRAINT hr_events_kind_check,
 ADD CONSTRAINT hr_events_kind_check CHECK(kind IN ('profile','shift','cancel','in','out','leave','payroll','approve','reject','void','notice','seen'));
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
