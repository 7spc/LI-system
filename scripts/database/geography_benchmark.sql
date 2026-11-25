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
\echo Baseline: no geography index
SELECT format('SELECT %L AS scenario; EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) %s;',label || ' run ' || r,query)
FROM geo_cases CROSS JOIN generate_series(1,2) r ORDER BY label,r
\gexec
CREATE INDEX geo_benchmark_type_status_idx ON geo_benchmark (governorate_id,type,status);
ANALYZE geo_benchmark;
\echo Candidate: geography composite index
SELECT format('SELECT %L AS scenario; EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) %s;',label || ' run ' || r,query)
FROM geo_cases CROSS JOIN generate_series(1,2) r ORDER BY label,r
\gexec
SELECT pg_size_pretty(pg_relation_size('geo_benchmark_type_status_idx')) AS index_size;
ROLLBACK;
