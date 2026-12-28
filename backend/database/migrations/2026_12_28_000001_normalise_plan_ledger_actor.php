<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION lab_registration.publish_plan(actor text,ver bigint,epoch bigint,k text,expected integer,payload jsonb)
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
 VALUES(k,expected+1,payload,upper(actor)::lab_registration.ref);
 RETURN expected+1;
END $$;
SQL);
    }
};
