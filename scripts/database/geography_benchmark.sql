-- Synthetic comparison only. Run in disposable CI database as schema owner.
\set ON_ERROR_STOP on
BEGIN;
SET LOCAL statement_timeout = '60s';
CREATE TEMP TABLE geo_benchmark (LIKE public.organizations INCLUDING DEFAULTS) ON COMMIT DROP;
INSERT INTO geo_benchmark (id, type, display_name, status, governorate_id)
SELECT lpad(n::text,26,'0'),
       (ARRAY['laboratory','pharmacy','doctor'])[1+n%3],
       'Synthetic system',
       (ARRAY['active','pending_activation','suspended','expired'])[1+n%4],
       g.id
FROM generate_series(1,100000) AS n
JOIN (SELECT id, row_number() OVER (ORDER BY id) AS rn
      FROM public.governorates WHERE country_id='IQ') AS g ON g.rn=1+n%19;
ANALYZE geo_benchmark;
SELECT version(), count(*) AS synthetic_rows FROM geo_benchmark;
\echo Baseline: no geography index
EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON)
SELECT id FROM geo_benchmark
WHERE governorate_id = (SELECT id FROM public.governorates WHERE country_id='IQ' AND code='LI-IQ-ANBAR')
AND type='laboratory' AND status='active';
CREATE INDEX geo_benchmark_type_status_idx ON geo_benchmark (governorate_id,type,status);
ANALYZE geo_benchmark;
\echo Candidate: geography composite index
EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON)
SELECT id FROM geo_benchmark
WHERE governorate_id = (SELECT id FROM public.governorates WHERE country_id='IQ' AND code='LI-IQ-ANBAR')
AND type='laboratory' AND status='active';
ROLLBACK;
