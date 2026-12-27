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
CREATE TABLE laboratory_workspace.task_events (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 token char(26) NOT NULL, actor char(26) NOT NULL,
 kind text NOT NULL CHECK(kind IN ('assign','begin','submit','close','return','cancel')),
 member char(26) NOT NULL, task char(26) NOT NULL, revision integer NOT NULL CHECK(revision>0),
 UNIQUE(organization_id,task,revision), payload text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,token)
);
CREATE INDEX task_time ON laboratory_workspace.task_events(organization_id,created_at,token);
ALTER TABLE laboratory_workspace.task_events ENABLE ROW LEVEL SECURITY;
ALTER TABLE laboratory_workspace.task_events FORCE ROW LEVEL SECURITY;
CREATE POLICY task_scope ON laboratory_workspace.task_events FOR ALL TO li_app
 USING (organization_id::text=current_setting('li.organization_id',true))
 WITH CHECK (organization_id::text=current_setting('li.organization_id',true));
REVOKE ALL ON laboratory_workspace.task_events FROM PUBLIC,li_app;
GRANT SELECT,INSERT(organization_id,token,actor,kind,member,task,revision,payload) ON laboratory_workspace.task_events TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
