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
CREATE TABLE IF NOT EXISTS laboratory_workspace.mobile_profile (
 account char(26) PRIMARY KEY REFERENCES laboratory_workspace.app_accounts(id),
 revision integer NOT NULL CHECK(revision>0), payload text NOT NULL
);
ALTER TABLE laboratory_workspace.mobile_profile ENABLE ROW LEVEL SECURITY;
ALTER TABLE laboratory_workspace.mobile_profile FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS my_profile ON laboratory_workspace.mobile_profile;
CREATE POLICY my_profile ON laboratory_workspace.mobile_profile TO li_app
 USING(account::text=current_setting('li.patient',true)) WITH CHECK(account::text=current_setting('li.patient',true));
GRANT SELECT,INSERT,UPDATE(payload,revision),DELETE ON laboratory_workspace.mobile_profile TO li_app;
CREATE TABLE IF NOT EXISTS laboratory_workspace.pins (
 organization_id char(26) PRIMARY KEY REFERENCES public.organizations(id),
 latitude numeric(9,6) NOT NULL CHECK(latitude BETWEEN -90 AND 90),
 longitude numeric(9,6) NOT NULL CHECK(longitude BETWEEN -180 AND 180)
);
ALTER TABLE laboratory_workspace.pins ENABLE ROW LEVEL SECURITY;
ALTER TABLE laboratory_workspace.pins FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS my_pin ON laboratory_workspace.pins;
CREATE POLICY my_pin ON laboratory_workspace.pins TO li_app
 USING(organization_id::text=current_setting('li.organization_id',true)) WITH CHECK(organization_id::text=current_setting('li.organization_id',true));
GRANT SELECT,INSERT,UPDATE(latitude,longitude),DELETE ON laboratory_workspace.pins TO li_app;
CREATE OR REPLACE FUNCTION laboratory_workspace.visible_pins()
RETURNS TABLE(org text,lat numeric,lng numeric) LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT p.organization_id::text,p.latitude,p.longitude FROM laboratory_workspace.pins p
 JOIN laboratory_workspace.directory25(date_trunc('month',now() AT TIME ZONE 'Asia/Baghdad')::date) d ON d.org=p.organization_id::text
 WHERE current_setting('li.patient',true) IS NOT NULL
$$;
REVOKE ALL ON FUNCTION laboratory_workspace.visible_pins() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION laboratory_workspace.visible_pins() TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
