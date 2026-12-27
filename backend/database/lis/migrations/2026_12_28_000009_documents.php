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
ALTER TABLE laboratory_workspace.demo_roles DROP CONSTRAINT demo_roles_duty_check,
 ADD CONSTRAINT demo_roles_duty_check CHECK(duty IN ('none','desk','labels','reviewer','quality','archive') OR duty ~ '^result:[A-Za-z0-9]{1,26}$');
CREATE TABLE laboratory_workspace.document_events (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 token char(26) NOT NULL, actor char(26) NOT NULL,
 kind text NOT NULL CHECK(kind IN ('create','revise','attach','archive','restore')),
 document_id char(26) NOT NULL, revision integer NOT NULL CHECK(revision>0), content text,
 UNIQUE(organization_id,document_id,revision),
 CHECK ((kind IN ('create','revise','attach'))=(content IS NOT NULL)),
 payload text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,token)
);
CREATE INDEX document_time ON laboratory_workspace.document_events(organization_id,created_at,token);
ALTER TABLE laboratory_workspace.document_events ENABLE ROW LEVEL SECURITY;
ALTER TABLE laboratory_workspace.document_events FORCE ROW LEVEL SECURITY;
CREATE POLICY document_scope ON laboratory_workspace.document_events FOR ALL TO li_app
 USING (organization_id::text=current_setting('li.organization_id',true))
 WITH CHECK (organization_id::text=current_setting('li.organization_id',true));
REVOKE ALL ON laboratory_workspace.document_events FROM PUBLIC,li_app;
GRANT SELECT,INSERT(organization_id,token,actor,kind,document_id,revision,content,payload) ON laboratory_workspace.document_events TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
