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
 IF current_database()<>'li_browser_pilot_test' OR current_user<>'fixture_admin' THEN
  RAISE EXCEPTION 'Local demonstration only';
 END IF;
END $$;
-- Only fixed synthetic scenario numbers. No identifiers or free text from patients.
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_entries (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 scenario smallint NOT NULL CHECK (scenario BETWEEN 1 AND 60),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY (organization_id,scenario)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_prices (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 item smallint NOT NULL CHECK (item BETWEEN 1 AND 12),
 revision integer NOT NULL CHECK (revision > 0),
 price integer NOT NULL CHECK (price BETWEEN 0 AND 99999999),
 minutes integer NOT NULL CHECK (minutes BETWEEN 1 AND 43200),
 enabled boolean NOT NULL,
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY (organization_id,item,revision)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_orders (
 organization_id char(26) NOT NULL,
 ticket uuid NOT NULL,
 scenario smallint NOT NULL,
 channel text NOT NULL CHECK(channel IN ('walk','referral')),
 urgent boolean NOT NULL,
 lines jsonb NOT NULL CHECK(jsonb_typeof(lines)='array' AND jsonb_array_length(lines) BETWEEN 1 AND 12),
 total bigint NOT NULL CHECK(total>=0),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,ticket),
 FOREIGN KEY(organization_id,scenario) REFERENCES laboratory_workspace.demo_entries(organization_id,scenario)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_steps (
 organization_id char(26) NOT NULL,
 ticket uuid NOT NULL,
 stage smallint NOT NULL CHECK(stage BETWEEN 1 AND 2),
 action text NOT NULL CHECK(action IN ('start','done','cancel')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,ticket,stage),
 FOREIGN KEY(organization_id,ticket) REFERENCES laboratory_workspace.demo_orders(organization_id,ticket)
);
ALTER TABLE laboratory_workspace.demo_entries DROP CONSTRAINT IF EXISTS demo_entries_scenario_check;
ALTER TABLE laboratory_workspace.demo_entries ADD CONSTRAINT demo_entries_scenario_check CHECK(scenario BETWEEN 1 AND 32000);
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_roles (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id), member char(26) NOT NULL,
 revision integer NOT NULL, duty text NOT NULL CHECK(duty IN ('none','desk','labels')),
 granted_by char(26) NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,member,revision)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.demo_labels (
 organization_id char(26) NOT NULL, ticket uuid NOT NULL,
 barcode varchar(14) NOT NULL CHECK(barcode ~ '^[0-9]{14}$'),
 revision integer NOT NULL, action text NOT NULL CHECK(action IN ('issue','receive','reject','reprint')),
 actor char(26) NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,ticket,revision), UNIQUE(organization_id,barcode,revision),
 FOREIGN KEY(organization_id,ticket) REFERENCES laboratory_workspace.demo_orders(organization_id,ticket)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.patient_registry (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 id char(26) NOT NULL, payload text NOT NULL, lookup char(64) NOT NULL,
 recorded_by char(26) NOT NULL, consent_by text NOT NULL CHECK(consent_by IN ('self','guardian')),
 notice_version text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY (organization_id,id), UNIQUE(organization_id,lookup)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.intakes (
 organization_id char(26) NOT NULL, id char(26) NOT NULL, patient char(26) NOT NULL,
 notice_version text NOT NULL DEFAULT 'v21', actor char(26) NOT NULL, urgent boolean NOT NULL, memo text NOT NULL, lines jsonb NOT NULL,
 gross integer NOT NULL CHECK (gross>=0), discount integer NOT NULL CHECK(discount BETWEEN 0 AND gross),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,id),
 FOREIGN KEY(organization_id,patient) REFERENCES laboratory_workspace.patient_registry(organization_id,id)
);
CREATE INDEX IF NOT EXISTS intake_patient ON laboratory_workspace.intakes(organization_id,patient,created_at DESC);
CREATE TABLE IF NOT EXISTS laboratory_workspace.intake_events (
 organization_id char(26) NOT NULL, intake char(26) NOT NULL, token char(26) NOT NULL,
 actor char(26) NOT NULL, kind text NOT NULL, amount integer NOT NULL DEFAULT 0,
 code varchar(14), created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,token),
 FOREIGN KEY(organization_id,intake) REFERENCES laboratory_workspace.intakes(organization_id,id),
 CHECK ((kind='payment' AND amount>0 AND code IS NULL) OR
 (kind IN ('issue','receive','reject','reprint') AND amount=0 AND code IS NOT NULL AND code ~ '^[0-9]{14}$'))
);
CREATE UNIQUE INDEX IF NOT EXISTS intake_code ON laboratory_workspace.intake_events(organization_id,code) WHERE kind='issue';
CREATE UNIQUE INDEX IF NOT EXISTS intake_final ON laboratory_workspace.intake_events(organization_id,code) WHERE kind IN ('receive','reject');
CREATE INDEX IF NOT EXISTS intake_history ON laboratory_workspace.intake_events(organization_id,intake,created_at);
ALTER TABLE laboratory_workspace.demo_roles DROP CONSTRAINT IF EXISTS demo_roles_duty_check;
ALTER TABLE laboratory_workspace.demo_roles ADD CONSTRAINT demo_roles_duty_check
 CHECK(duty IN ('none','desk','labels','reviewer') OR duty ~ '^result:[A-Za-z0-9]{1,26}$');
CREATE TABLE IF NOT EXISTS laboratory_workspace.sections (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 section varchar(26) NOT NULL, revision integer NOT NULL, title varchar(64) NOT NULL,
 enabled boolean NOT NULL, actor char(26) NOT NULL, created_at timestamptz DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,section,revision)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.routing (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 assay varchar(24) NOT NULL, revision integer NOT NULL, section varchar(26) NOT NULL,
 actor char(26) NOT NULL, created_at timestamptz DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,assay,revision)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.result_versions (
 organization_id char(26) NOT NULL, intake char(26) NOT NULL, assay varchar(24) NOT NULL,
 revision integer NOT NULL CHECK(revision>0), section varchar(26) NOT NULL, sample varchar(14) NOT NULL,
 payload text NOT NULL, stage text NOT NULL CHECK(stage IN ('draft','review')),
 actor char(26) NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,intake,assay,revision),
 FOREIGN KEY(organization_id,intake) REFERENCES laboratory_workspace.intakes(organization_id,id)
);
ALTER TABLE laboratory_workspace.intakes ALTER COLUMN notice_version SET DEFAULT 'v23';
ALTER TABLE laboratory_workspace.result_versions DROP CONSTRAINT IF EXISTS result_versions_stage_check;
ALTER TABLE laboratory_workspace.result_versions ADD CONSTRAINT result_versions_stage_check
 CHECK(stage IN ('draft','review','returned','approved'));
ALTER TABLE laboratory_workspace.result_versions ADD COLUMN IF NOT EXISTS reason text;
CREATE TABLE IF NOT EXISTS laboratory_workspace.report_styles (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 revision integer NOT NULL, actor char(26) NOT NULL, payload text NOT NULL,
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(), PRIMARY KEY(organization_id,revision)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.issued_reports (
 organization_id char(26) NOT NULL, intake char(26) NOT NULL, serial char(26) NOT NULL,
 actor char(26) NOT NULL, payload text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,intake), UNIQUE(organization_id,serial),
 FOREIGN KEY(organization_id,intake) REFERENCES laboratory_workspace.intakes(organization_id,id)
);
CREATE TABLE IF NOT EXISTS laboratory_workspace.operations (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id),
 token char(26) NOT NULL, actor char(26) NOT NULL,
 kind text NOT NULL CHECK(kind IN ('supplier','item','buy','pay','issue','loss','expense')),
 payload text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(organization_id,token)
);
CREATE INDEX IF NOT EXISTS operations_time ON laboratory_workspace.operations(organization_id,created_at);
DO $$
DECLARE rel text;
BEGIN
 FOREACH rel IN ARRAY ARRAY['demo_entries','demo_prices','demo_orders','demo_steps','demo_roles','demo_labels','patient_registry','intakes','intake_events','sections','routing','result_versions','report_styles','issued_reports','operations'] LOOP
  EXECUTE format('ALTER TABLE laboratory_workspace.%I ENABLE ROW LEVEL SECURITY',rel);
  EXECUTE format('ALTER TABLE laboratory_workspace.%I FORCE ROW LEVEL SECURITY',rel);
  EXECUTE format('DROP POLICY IF EXISTS demo_scope ON laboratory_workspace.%I',rel);
  EXECUTE format('CREATE POLICY demo_scope ON laboratory_workspace.%I FOR ALL TO li_app
     USING (organization_id::text=current_setting(''li.organization_id'',true))
     WITH CHECK (organization_id::text=current_setting(''li.organization_id'',true))',rel);
  EXECUTE format('REVOKE ALL ON laboratory_workspace.%I FROM PUBLIC,li_app',rel);
  EXECUTE format('GRANT SELECT ON laboratory_workspace.%I TO li_app',rel);
 END LOOP;
END $$;
GRANT INSERT(organization_id,scenario) ON laboratory_workspace.demo_entries TO li_app;
GRANT INSERT(organization_id,item,revision,price,minutes,enabled) ON laboratory_workspace.demo_prices TO li_app;
GRANT INSERT(organization_id,ticket,scenario,channel,urgent,lines,total) ON laboratory_workspace.demo_orders TO li_app;
GRANT INSERT(organization_id,ticket,stage,action) ON laboratory_workspace.demo_steps TO li_app;
GRANT INSERT(organization_id,member,revision,duty,granted_by) ON laboratory_workspace.demo_roles TO li_app;
GRANT INSERT(organization_id,ticket,barcode,revision,action,actor) ON laboratory_workspace.demo_labels TO li_app;
GRANT INSERT(organization_id,id,payload,lookup,recorded_by,consent_by,notice_version)
 ON laboratory_workspace.patient_registry TO li_app;
GRANT INSERT(organization_id,id,patient,actor,urgent,memo,lines,gross,discount) ON laboratory_workspace.intakes TO li_app;
GRANT INSERT(organization_id,intake,token,actor,kind,amount,code) ON laboratory_workspace.intake_events TO li_app;
GRANT INSERT(organization_id,section,revision,title,enabled,actor) ON laboratory_workspace.sections TO li_app;
GRANT INSERT(organization_id,assay,revision,section,actor) ON laboratory_workspace.routing TO li_app;
GRANT INSERT(organization_id,intake,assay,revision,section,sample,payload,stage,actor,reason) ON laboratory_workspace.result_versions TO li_app;
GRANT INSERT(organization_id,revision,actor,payload) ON laboratory_workspace.report_styles TO li_app;
GRANT INSERT(organization_id,intake,serial,actor,payload) ON laboratory_workspace.issued_reports TO li_app;
GRANT INSERT(organization_id,token,actor,kind,payload) ON laboratory_workspace.operations TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
