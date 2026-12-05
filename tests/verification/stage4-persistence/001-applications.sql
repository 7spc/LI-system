-- Verification schema only. This directory is not loaded by Laravel migrations.
\set ON_ERROR_STOP on
BEGIN;
DO $guard$
BEGIN
    IF current_database() <> 'li_stage4_persistence_test'
       OR current_user <> 'stage4_fixture_owner'
       OR host(inet_server_addr()) IS DISTINCT FROM '127.0.0.1'
       OR current_setting('application_name') <> 'li-stage4-synthetic'
       OR EXISTS (
           SELECT FROM pg_roles WHERE rolname IN (current_user, 'stage4_fixture_intake', 'stage4_fixture_reader')
             AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb)
       ) THEN
        RAISE EXCEPTION 'Stage 4 persistence is restricted to the disposable synthetic cluster';
    END IF;
END
$guard$;

CREATE SCHEMA stage4_fixture;
REVOKE ALL ON SCHEMA stage4_fixture FROM PUBLIC;
CREATE TABLE stage4_fixture.applications (
    id varchar(26) PRIMARY KEY CHECK (id ~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'),
    lab_name varchar(120) NOT NULL CHECK (length(btrim(lab_name)) > 0),
    contact_name varchar(120) NOT NULL CHECK (length(btrim(contact_name)) > 0),
    contact_email varchar(254) NOT NULL CHECK (contact_email ~ '^[^[:space:]@]+@example[.]test$'),
    governorate_id varchar(26) NOT NULL CHECK (governorate_id = '01KB0000000000000000000006'),
    district_id varchar(26) NOT NULL CHECK (district_id = '01KB0000000000000000000201'),
    subdistrict_id varchar(26) NOT NULL CHECK (subdistrict_id = '01KB0000000000000000000202'),
    submitted_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    proof_digest varchar(64) UNIQUE CHECK (proof_digest ~ '^[0-9a-f]{64}$'),
    proof_expires_at timestamptz NOT NULL CHECK (proof_expires_at > submitted_at),
    verified_at timestamptz,
    CHECK ((verified_at IS NULL AND proof_digest IS NOT NULL) OR
           (verified_at IS NOT NULL AND verified_at >= submitted_at AND verified_at < proof_expires_at AND proof_digest IS NULL))
);

CREATE INDEX stage4_fixture_queue ON stage4_fixture.applications (verified_at, id)
WHERE verified_at IS NOT NULL;

-- Distinct roles; the reviewer can only see the projection, never the base table.
CREATE VIEW stage4_fixture.review_queue WITH (security_barrier = true) AS
SELECT id, lab_name, governorate_id, district_id, subdistrict_id, verified_at,
       'pending_review'::text AS state
FROM stage4_fixture.applications WHERE verified_at IS NOT NULL;

REVOKE ALL ON TABLE stage4_fixture.applications, stage4_fixture.review_queue FROM PUBLIC;
GRANT USAGE ON SCHEMA stage4_fixture TO stage4_fixture_intake, stage4_fixture_reader;
GRANT INSERT (id, lab_name, contact_name, contact_email, governorate_id, district_id,
              subdistrict_id, proof_digest, proof_expires_at)
ON stage4_fixture.applications TO stage4_fixture_intake;
GRANT SELECT (id, proof_digest, proof_expires_at, verified_at),
      UPDATE (proof_digest, verified_at)
ON stage4_fixture.applications TO stage4_fixture_intake;
GRANT SELECT ON stage4_fixture.review_queue TO stage4_fixture_reader;
COMMIT;
