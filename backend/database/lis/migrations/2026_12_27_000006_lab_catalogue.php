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
ALTER TABLE laboratory_workspace.demo_prices DROP CONSTRAINT demo_prices_item_check,
 ADD COLUMN definition jsonb,
 ADD CHECK(item > 0 AND (item <= 12 OR (definition IS NOT NULL AND definition ? 'code' AND definition ? 'title')));
GRANT INSERT(definition) ON laboratory_workspace.demo_prices TO li_app;
CREATE FUNCTION laboratory_workspace.menu289()
RETURNS TABLE(org text,item smallint,revision integer,price integer,code text,title text)
LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT p.*,d.definition->>'code',d.definition->>'title'
 FROM laboratory_workspace.prices25() p JOIN laboratory_workspace.demo_prices d
 ON d.organization_id::text=p.org AND d.item=p.item AND d.revision=p.revision
$$;
REVOKE ALL ON FUNCTION laboratory_workspace.menu289() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION laboratory_workspace.menu289() TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
