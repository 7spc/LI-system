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
SET LOCAL search_path=laboratory_workspace,pg_catalog;
CREATE TABLE IF NOT EXISTS app_accounts (
 id char(26) PRIMARY KEY, login_key char(64) UNIQUE NOT NULL, secret text NOT NULL, profile text NOT NULL,
 created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE TABLE IF NOT EXISTS openings (
 organization_id char(26) NOT NULL REFERENCES public.organizations(id), starts timestamptz NOT NULL,
 actor char(26) NOT NULL, PRIMARY KEY(organization_id,starts)
);
ALTER TABLE openings ADD COLUMN IF NOT EXISTS closed boolean NOT NULL DEFAULT false;
GRANT UPDATE(closed) ON openings TO li_app;
CREATE TABLE IF NOT EXISTS bookings (
 id char(26) PRIMARY KEY, organization_id char(26) NOT NULL, starts timestamptz NOT NULL,
 account char(26) NOT NULL REFERENCES app_accounts(id), payload text NOT NULL,
 state text NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','confirmed','cancelled','declined','arrived')),
 intake char(26), actor char(26), updated_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 FOREIGN KEY(organization_id,starts) REFERENCES openings(organization_id,starts),
 FOREIGN KEY(organization_id,intake) REFERENCES intakes(organization_id,id),
 CHECK((state='arrived')=(intake IS NOT NULL)), UNIQUE(organization_id,intake)
);
CREATE UNIQUE INDEX IF NOT EXISTS reserved_time ON bookings(organization_id,starts) WHERE state NOT IN ('cancelled','declined');
CREATE UNIQUE INDEX IF NOT EXISTS person_time ON bookings(account,starts) WHERE state NOT IN ('cancelled','declined');
ALTER TABLE app_accounts ENABLE ROW LEVEL SECURITY;
ALTER TABLE app_accounts FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS own_account ON app_accounts;
CREATE POLICY own_account ON app_accounts TO li_app USING (id::text=current_setting('li.patient',true) OR login_key::text=current_setting('li.login_key',true))
 WITH CHECK(id::text=current_setting('li.patient',true));
ALTER TABLE openings ENABLE ROW LEVEL SECURITY;
ALTER TABLE openings FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS lab_opening ON openings;
CREATE POLICY lab_opening ON openings TO li_app USING(organization_id::text=current_setting('li.organization_id',true));
ALTER TABLE bookings ENABLE ROW LEVEL SECURITY;
ALTER TABLE bookings FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS booking_party ON bookings;
CREATE POLICY booking_party ON bookings TO li_app USING(organization_id::text=current_setting('li.organization_id',true) OR account::text=current_setting('li.patient',true));
GRANT SELECT,INSERT ON app_accounts,openings,bookings TO li_app;
GRANT UPDATE(state,actor,intake,updated_at) ON bookings TO li_app;
CREATE OR REPLACE FUNCTION laboratory_workspace.directory25(month_day date)
RETURNS TABLE(org text,title text,province text,district text,plan text,priority integer,quota integer,delivery boolean,ends timestamptz,used bigint)
LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT r.organization_id::text,w.laboratory_name::text,coalesce(loc.province,g.name_ar)::text,coalesce(loc.district,d.name_ar)::text,
 v.details->>'ar',(v.details->>'priority')::integer,(v.details->>'slots')::integer+coalesce(x.extra,0)::integer,
 coalesce((v.details->'features') ? 'delivery',false),s.ends_at,
 (SELECT count(*) FROM laboratory_workspace.bookings b WHERE b.organization_id=r.organization_id
 AND b.state NOT IN ('cancelled','declined') AND date_trunc('month',b.starts AT TIME ZONE 'Asia/Baghdad')::date=month_day)
 FROM lab_registration.manager_activation_receipts r
 JOIN public.organizations company ON company.id=r.organization_id AND company.type='laboratory' AND company.status='active'
 JOIN public.organization_modules module ON module.organization_id=company.id AND module.module_key='laboratory' AND module.status='enabled'
 JOIN lab_registration.web_intakes w ON w.application_id=r.application_id
 JOIN lab_registration.plan_versions v ON v.code=w.requested_tier AND v.revision=w.plan_revision
 JOIN lab_registration.current_review_evidence e ON e.application_id=w.application_id
 JOIN public.governorates g ON g.id=e.governorate_id
 JOIN public.districts d ON d.id=e.district_id
 LEFT JOIN lab_registration.declared_locations loc ON loc.application_id=w.application_id
 CROSS JOIN LATERAL lab_registration.subscription_state(r.organization_id) s
 LEFT JOIN LATERAL (SELECT extra FROM lab_registration.monthly_boost m WHERE m.application_id=r.application_id AND m.month_start=month_day ORDER BY revision DESC LIMIT 1) x ON true
 WHERE s.state IN ('active','soon') AND current_database()='li_browser_pilot_test'
$$;
CREATE OR REPLACE FUNCTION laboratory_workspace.open25()
RETURNS TABLE(org text,starts timestamptz) LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT o.organization_id::text,o.starts FROM laboratory_workspace.openings o
 WHERE NOT o.closed AND o.starts>clock_timestamp() AND NOT EXISTS (SELECT 1 FROM laboratory_workspace.bookings b
 WHERE b.organization_id=o.organization_id AND b.starts=o.starts AND b.state NOT IN ('cancelled','declined'))
$$;
CREATE OR REPLACE FUNCTION laboratory_workspace.prices25()
RETURNS TABLE(org text,item smallint,revision integer,price integer) LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT p.organization_id::text,p.item,p.revision,p.price FROM
 (SELECT DISTINCT ON (organization_id,item) * FROM laboratory_workspace.demo_prices ORDER BY organization_id,item,revision DESC) p WHERE p.enabled
$$;
CREATE OR REPLACE FUNCTION laboratory_workspace.progress25()
RETURNS TABLE(booking text,received boolean,ready boolean,report text) LANGUAGE sql SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT b.id::text,EXISTS(SELECT 1 FROM laboratory_workspace.intake_events a WHERE a.organization_id=b.organization_id AND a.intake=b.intake AND a.kind='receive'),
 r.serial IS NOT NULL, CASE WHEN d.delivery THEN r.payload END
 FROM laboratory_workspace.bookings b LEFT JOIN laboratory_workspace.issued_reports r ON r.organization_id=b.organization_id AND r.intake=b.intake
 LEFT JOIN laboratory_workspace.directory25(date_trunc('month',now() AT TIME ZONE 'Asia/Baghdad')::date) d ON d.org=b.organization_id::text
 WHERE b.account::text=current_setting('li.patient',true) AND b.state='arrived'
$$;
REVOKE ALL ON FUNCTION directory25(date),open25(),prices25(),progress25() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION directory25(date),open25(),prices25(),progress25() TO li_app;
GRANT INSERT(notice_version) ON intakes TO li_app;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Restore the matched pre-upgrade database and application backup.');
    }
};
