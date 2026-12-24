<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.census_directory (
 province text NOT NULL, district text NOT NULL, area text NOT NULL,
 PRIMARY KEY(province,district,area)
);
CREATE TABLE lab_registration.declared_locations (
 application_id lab_registration.ref PRIMARY KEY REFERENCES lab_registration.approval_cases(application_id),
 province text NOT NULL, district text NOT NULL,
 verified_match boolean NOT NULL
);
REVOKE ALL ON lab_registration.census_directory,lab_registration.declared_locations FROM PUBLIC;
CREATE TABLE lab_registration.portal_publications (
 revision integer PRIMARY KEY,
 details jsonb NOT NULL CHECK (jsonb_typeof(details)='object' AND octet_length(details::text)<145000),
 editor text NOT NULL,
 published_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
INSERT INTO lab_registration.portal_publications VALUES (1,'{}','initial',DEFAULT);
CREATE VIEW lab_registration.live_portal AS
 SELECT revision,details FROM lab_registration.portal_publications ORDER BY revision DESC LIMIT 1;
CREATE FUNCTION lab_registration.publish_portal(actor text,ver bigint,epoch bigint,expected integer,payload jsonb)
RETURNS integer LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 PERFORM lab_registration.fence_laboratory_reviewer(actor,ver,epoch);
 LOCK TABLE lab_registration.portal_publications IN SHARE ROW EXCLUSIVE MODE;
 IF expected IS DISTINCT FROM (SELECT revision FROM lab_registration.live_portal) THEN RETURN 0; END IF;
 INSERT INTO lab_registration.portal_publications VALUES (expected+1,payload,actor,DEFAULT);
 RETURN expected+1;
END $$;
REVOKE ALL ON lab_registration.portal_publications,lab_registration.live_portal FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.publish_portal(text,bigint,bigint,integer,jsonb) FROM PUBLIC;
CREATE TABLE lab_registration.corrections (
 original lab_registration.ref PRIMARY KEY REFERENCES lab_registration.web_intakes(request_id),
 proof text UNIQUE NOT NULL,
 valid_until timestamptz NOT NULL,
 replacement lab_registration.ref UNIQUE REFERENCES lab_registration.web_intakes(request_id)
);
REVOKE ALL ON lab_registration.corrections FROM PUBLIC;
CREATE FUNCTION lab_registration.correct_intake(secret text, fresh text, title text, tag text, contact text,
 profile text, tier text, term text, slots integer, version integer)
RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE prior lab_registration.ref;
BEGIN
 SELECT c.original INTO prior FROM lab_registration.corrections c
 JOIN lab_registration.web_intakes w ON w.request_id=c.original
 JOIN lab_registration.application_rejections r ON r.application_id=w.application_id
 WHERE c.proof=secret AND c.replacement IS NULL AND c.valid_until>clock_timestamp()
 AND r.reason='incomplete' AND w.email_tag=tag FOR UPDATE OF c,w;
 IF NOT FOUND THEN RETURN false; END IF;
 UPDATE lab_registration.web_intakes SET email_tag=encode(sha256(convert_to('retired:'||prior::text,'UTF8')),'hex')
 WHERE request_id=prior;
 INSERT INTO lab_registration.web_intakes(request_id,laboratory_name,email_tag,sealed_contact,sealed_profile,
 requested_tier,requested_term,requested_slots,plan_revision)
 VALUES(fresh::lab_registration.ref,title,tag,contact,profile,tier,term,slots,version);
 UPDATE lab_registration.corrections SET replacement=fresh::lab_registration.ref WHERE original=prior;
 RETURN true;
END $$;
REVOKE ALL ON FUNCTION lab_registration.correct_intake(text,text,text,text,text,text,text,text,integer,integer) FROM PUBLIC;
SQL);
        $rows = [];
        $tree = json_decode(file_get_contents(resource_path('iraq.json')), true, 8, JSON_THROW_ON_ERROR);
        foreach ($tree as $province=>$districts) {
            foreach ($districts as $district=>$areas) {
                foreach ($areas as $area) {
                    $rows[] = compact('province','district','area');
                }
            }
        }
        DB::table('lab_registration.census_directory')->insert($rows);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve publication history.');
    }
};
