-- Synthetic evidence only; never run against production. Requires psql and migrated disposable DB.
\set ON_ERROR_STOP on
\if :{?rows}
\else
\set rows 100000
\endif
BEGIN;
SET LOCAL statement_timeout = '120s';
CREATE TEMP TABLE geo_config (n integer CHECK (n BETWEEN 100000 AND 1000000));
INSERT INTO geo_config VALUES (:rows);
DO $$
BEGIN
  IF current_database() <> 'li_test' THEN RAISE EXCEPTION 'Expected disposable li_test'; END IF;
  IF (SELECT count(*) FROM public.governorates WHERE country_id='IQ') <> 19 THEN
    RAISE EXCEPTION 'Expected 19 Iraqi governorates';
  END IF;
END $$;
CREATE TEMP TABLE geo_benchmark (LIKE public.organizations INCLUDING DEFAULTS INCLUDING CONSTRAINTS) ON COMMIT DROP;
-- Deliberately skewed synthetic distribution, not official population statistics.
WITH ranked AS (
  SELECT id, row_number() OVER (ORDER BY code) AS rn
  FROM public.governorates WHERE country_id='IQ'
), generated AS (
  SELECT n, CASE WHEN n%10 < 3 THEN 3
                 ELSE 1 + ((n/10)%19) END AS rn
  FROM generate_series(1,(SELECT n FROM geo_config)) AS n
)
INSERT INTO geo_benchmark (id,type,display_name,status,governorate_id)
SELECT lpad(n::text,26,'0'),
       (ARRAY['laboratory','pharmacy','doctor'])[1+(n/190)%3],
       'Synthetic system',
       (ARRAY['active','pending_activation','suspended','expired'])[1+(n/570)%4],
       g.id
FROM generated JOIN ranked g USING (rn);
DO $$
BEGIN
  IF (SELECT count(*) FROM geo_benchmark) <> (SELECT n FROM geo_config)
     OR (SELECT count(DISTINCT governorate_id) FROM geo_benchmark) <> 19 THEN
    RAISE EXCEPTION 'Synthetic row count or governorate coverage incorrect';
  END IF;
END $$;
-- Keep the real primary key, status/type and both sibling geographic indexes in each arm.
ALTER TABLE geo_benchmark ADD PRIMARY KEY (id);
CREATE INDEX geo_control_status_type ON geo_benchmark (status,type);
CREATE INDEX geo_control_district ON geo_benchmark (governorate_id,district_id);
CREATE INDEX geo_control_subdistrict ON geo_benchmark (district_id,subdistrict_id);
ANALYZE geo_benchmark;
SELECT version(), count(*) AS synthetic_rows FROM geo_benchmark;
SELECT g.code,count(*) FROM geo_benchmark b JOIN public.governorates g ON g.id=b.governorate_id GROUP BY g.code ORDER BY count(*) DESC;
-- Capture identical query cases and repeat twice in each phase. No forced index scans.
CREATE TEMP TABLE geo_cases AS
WITH counts AS (
  SELECT governorate_id, count(*) AS n FROM geo_benchmark GROUP BY governorate_id
), selected AS (
  (SELECT governorate_id,'dense' AS label FROM counts ORDER BY n DESC,governorate_id LIMIT 1)
  UNION ALL
  (SELECT governorate_id,'sparse' FROM counts ORDER BY n,governorate_id LIMIT 1)
)
SELECT label || '-governorate' AS label, format('SELECT id FROM geo_benchmark WHERE governorate_id=%L',governorate_id) AS query FROM selected
UNION ALL
SELECT label || '-filtered',format('SELECT id FROM geo_benchmark WHERE governorate_id=%L AND type=%L AND status=%L',governorate_id,'laboratory','active') FROM selected
UNION ALL
SELECT label || '-limited',format('SELECT id FROM geo_benchmark WHERE governorate_id=%L AND type=%L AND status=%L ORDER BY id LIMIT 50',governorate_id,'laboratory','active') FROM selected;
-- Same statistics, literal values and order in both arms. Retain every full JSON plan.
CREATE TEMP TABLE geo_results (phase text, scenario text, run int, detail jsonb);
CREATE FUNCTION pg_temp.measure_geo(phase_name text) RETURNS void LANGUAGE plpgsql AS $$
DECLARE c record; plan jsonb;
BEGIN
  FOR c IN SELECT label,query,r FROM geo_cases CROSS JOIN generate_series(1,2) r ORDER BY label,r LOOP
    EXECUTE 'EXPLAIN (ANALYZE, BUFFERS, TIMING OFF, FORMAT JSON) ' || c.query INTO plan;
    INSERT INTO geo_results VALUES (phase_name,c.label,c.r,plan->0);
  END LOOP;
END $$;
-- Compare inserting the same 1,000 keys on equivalent copies. Leave the read sample untouched.
CREATE TEMP TABLE geo_write (LIKE geo_benchmark INCLUDING ALL);
INSERT INTO geo_write SELECT * FROM geo_benchmark;
CREATE TEMP TABLE geo_batch AS SELECT * FROM geo_benchmark ORDER BY id LIMIT 1000;
UPDATE geo_batch SET id = 'W' || substr(id,2);
SELECT pg_temp.measure_geo('baseline');
SAVEPOINT before_write;
\echo Baseline insert of 1000 additional rows
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF, FORMAT JSON) INSERT INTO geo_write SELECT * FROM geo_batch;
ROLLBACK TO before_write;
CREATE INDEX geo_benchmark_type_status_idx ON geo_benchmark (governorate_id,type,status);
CREATE INDEX geo_write_type_status_idx ON geo_write (governorate_id,type,status);
SELECT pg_temp.measure_geo('candidate');
\echo Candidate insert of 1000 additional rows
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF, FORMAT JSON) INSERT INTO geo_write SELECT * FROM geo_batch;
SELECT phase,scenario,run,jsonb_pretty(detail) FROM geo_results ORDER BY phase,scenario,run;
DO $$
BEGIN
  IF (SELECT count(*) FROM geo_results) <> 24 OR EXISTS (
    SELECT scenario FROM geo_results GROUP BY scenario
    HAVING count(*) <> 4 OR count(DISTINCT detail->'Plan'->'Actual Rows') <> 1
      OR min((detail->'Plan'->>'Actual Rows')::integer) = 0
  ) THEN RAISE EXCEPTION 'Geographic read samples disagree'; END IF;
END $$;
SELECT 'GEO_READ', phase,scenario,run,detail->'Plan'->>'Node Type' AS plan,
  detail->'Plan'->>'Actual Rows' AS rows,detail->>'Execution Time' AS milliseconds
  FROM geo_results ORDER BY scenario,phase,run;
SELECT 'GEO_SIZE',pg_relation_size('geo_benchmark_type_status_idx') AS bytes;
ROLLBACK;
