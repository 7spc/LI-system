<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.plan_heads (
    code text PRIMARY KEY CHECK (code ~ '^[a-z][a-z0-9_]{1,39}$'),
    revision integer NOT NULL CHECK(revision > 0)
);
CREATE TABLE lab_registration.plan_versions (
    code text REFERENCES lab_registration.plan_heads(code),
    revision integer NOT NULL,
    details jsonb NOT NULL CHECK(jsonb_typeof(details)='object'),
    changed_by lab_registration.ref,
    changed_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    PRIMARY KEY(code,revision)
);
ALTER TABLE lab_registration.plan_heads ADD FOREIGN KEY(code,revision)
    REFERENCES lab_registration.plan_versions(code,revision) DEFERRABLE INITIALLY DEFERRED;
CREATE TRIGGER immutable_plans BEFORE UPDATE OR DELETE ON lab_registration.plan_versions
    FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE VIEW lab_registration.current_plans AS
    SELECT code,revision,details FROM lab_registration.plan_heads JOIN lab_registration.plan_versions USING(code,revision);
REVOKE ALL ON lab_registration.plan_heads,lab_registration.plan_versions,lab_registration.current_plans FROM PUBLIC;
SQL);
        $features = ['walkins','results','delivery','statistics','templates','offers','finance','stock','ai','home','ads','devices','api','support'];
        foreach (['bronze','silver','gold','platinum','diamond'] as $i => $code) {
            $plan = [
                'ar' => ['برونزي','فضي','ذهبي','بلاتيني','ماسي'][$i], 'en' => ucfirst($code),
                'active' => true, 'slots' => [150,350,750,1500,3000][$i],
                'staff' => [3,6,12,25,50][$i], 'deputies' => [0,1,2,3,5][$i],
                'branches' => [0,0,0,2,5][$i], 'priority' => 5-$i,
                'monthly_iqd' => null, 'yearly_iqd' => null, 'monthly_usd' => null, 'yearly_usd' => null,
                'discount' => 0, 'features' => array_values(array_filter($features,
                    static fn ($k) => [0,0,0,0,1,1,2,2,2,2,3,3,4,3][array_search($k, $features, true)] <= $i)),
            ];
            DB::table('lab_registration.plan_heads')->insert(['code'=>$code,'revision'=>1]);
            DB::table('lab_registration.plan_versions')->insert(['code'=>$code,'revision'=>1,'details'=>json_encode($plan, JSON_THROW_ON_ERROR)]);
        }
        DB::unprepared(<<<'SQL'
SET CONSTRAINTS ALL IMMEDIATE;
-- Replace enumerations with referential checks in the same PostgreSQL transaction.
DO $$
DECLARE old_name text;
BEGIN
 SELECT conname INTO STRICT old_name FROM pg_constraint
 WHERE conrelid='lab_registration.approval_decisions'::regclass AND contype='c'
 AND pg_get_constraintdef(oid) LIKE '%bronze%';
 EXECUTE format('ALTER TABLE lab_registration.approval_decisions RENAME CONSTRAINT %I TO old_tier_set',old_name);
END $$;
ALTER TABLE lab_registration.approval_decisions
 ADD CONSTRAINT approved_plan_fk FOREIGN KEY(tier) REFERENCES lab_registration.plan_heads(code),
 ADD CONSTRAINT approved_terms CHECK ((event='approved' AND tier IS NOT NULL AND term IS NOT NULL AND term IN ('monthly','yearly'))
 OR (event='invalidated' AND tier IS NULL AND term IS NULL)), DROP CONSTRAINT old_tier_set;
ALTER TABLE lab_registration.manager_activation_receipts
 ADD FOREIGN KEY(tier) REFERENCES lab_registration.plan_heads(code), DROP CONSTRAINT manager_activation_receipts_tier_check;
ALTER TABLE lab_registration.web_intakes
 ADD COLUMN plan_revision integer,
 ADD FOREIGN KEY(requested_tier) REFERENCES lab_registration.plan_heads(code),
 ADD FOREIGN KEY(requested_tier,plan_revision) REFERENCES lab_registration.plan_versions(code,revision),
 ADD CONSTRAINT requested_plan_fields CHECK (num_nonnulls(requested_tier,requested_term,requested_slots,plan_revision)=0
 OR (num_nonnulls(requested_tier,requested_term,requested_slots)=3 AND requested_term IN ('monthly','yearly') AND requested_slots>0)),
 DROP CONSTRAINT valid_requested_plan;
CREATE FUNCTION lab_registration.pin_plan() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE current_revision integer;
BEGIN
 SELECT h.revision INTO current_revision FROM lab_registration.plan_heads h WHERE h.code=NEW.requested_tier FOR SHARE;
 IF current_revision IS NULL OR current_revision IS DISTINCT FROM NEW.plan_revision OR NOT EXISTS (
    SELECT FROM lab_registration.plan_versions v WHERE v.code=NEW.requested_tier AND v.revision=current_revision
      AND (v.details->>'active')::boolean AND (v.details->>'slots')::integer=NEW.requested_slots
 ) THEN RAISE EXCEPTION 'Plan changed' USING ERRCODE='P2502'; END IF;
 RETURN NEW;
END $$;
REVOKE ALL ON FUNCTION lab_registration.pin_plan() FROM PUBLIC;
CREATE TRIGGER pin_requested_plan BEFORE INSERT ON lab_registration.web_intakes
 FOR EACH ROW EXECUTE FUNCTION lab_registration.pin_plan();

CREATE FUNCTION lab_registration.publish_plan(actor text,ver bigint,epoch bigint,k text,expected integer,payload jsonb)
RETURNS integer LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE n integer;
BEGIN
 PERFORM lab_registration.fence_laboratory_reviewer(actor,ver,epoch);
 LOCK TABLE lab_registration.plan_heads IN SHARE ROW EXCLUSIVE MODE;
 SELECT revision INTO n FROM lab_registration.plan_heads WHERE code=k;
 IF coalesce(n,0) IS DISTINCT FROM expected THEN RETURN 0; END IF;
 IF NOT (payload->>'active')::boolean AND NOT EXISTS (
     SELECT FROM lab_registration.current_plans WHERE code<>k AND (details->>'active')::boolean
 ) THEN RETURN -1; END IF;
 INSERT INTO lab_registration.plan_heads(code,revision) VALUES(k,expected+1)
 ON CONFLICT(code) DO UPDATE SET revision=excluded.revision;
 INSERT INTO lab_registration.plan_versions(code,revision,details,changed_by)
 VALUES(k,expected+1,payload,actor::lab_registration.ref);
 RETURN expected+1;
END $$;
REVOKE ALL ON FUNCTION lab_registration.publish_plan(text,bigint,bigint,text,integer,jsonb) FROM PUBLIC;
SQL);
    }
};
