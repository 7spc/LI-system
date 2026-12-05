-- Synthetic PostgreSQL rehearsal only, never a production cleanup command.
\set ON_ERROR_STOP on
BEGIN;
SET LOCAL TIME ZONE 'UTC';

DO $guard$
BEGIN
    IF current_database() <> 'li_retention_test'
       OR current_user <> 'li_app'
       OR host(inet_server_addr()) IS DISTINCT FROM '127.0.0.1'
       OR (SELECT rolsuper OR rolbypassrls FROM pg_roles WHERE rolname = current_user) THEN
        RAISE EXCEPTION 'Run only as the restricted fixture role on a disposable loopback database';
    END IF;
END
$guard$;

CREATE TEMP TABLE rejected_retention_fixture (
    fixture_id text PRIMARY KEY,
    status text NOT NULL,
    rejected_at timestamptz,
    objection_open boolean NOT NULL DEFAULT false,
    contact_name text,
    contact_email text,
    identification_text text,
    private_reason text,
    redacted_at timestamptz,
    decision_code text NOT NULL
);
CREATE TEMP TABLE rejected_retention_fixture_audit (
    fixture_id text PRIMARY KEY,
    event text NOT NULL CHECK (event = 'synthetic_rejection_redacted'),
    checked_at timestamptz NOT NULL,
    rejected_at timestamptz NOT NULL,
    decision_code text NOT NULL
);

CREATE FUNCTION pg_temp.redact_due_fixtures(moment timestamptz, requested_limit integer)
RETURNS integer LANGUAGE sql AS $$
  WITH due AS (
    SELECT fixture_id FROM pg_temp.rejected_retention_fixture
    WHERE status = 'rejected' AND rejected_at <= moment - interval '90 days'
      AND NOT objection_open AND redacted_at IS NULL
    ORDER BY rejected_at, fixture_id
    LIMIT greatest(1, least(requested_limit, 100))
    FOR UPDATE SKIP LOCKED
  ), redacted AS (
    UPDATE pg_temp.rejected_retention_fixture AS f
      SET contact_name = NULL, contact_email = NULL, identification_text = NULL,
          private_reason = NULL, redacted_at = moment
    FROM due WHERE f.fixture_id = due.fixture_id AND NOT f.objection_open
    RETURNING f.fixture_id, f.rejected_at, f.decision_code
  ), audited AS (
    INSERT INTO pg_temp.rejected_retention_fixture_audit
      (fixture_id, event, checked_at, rejected_at, decision_code)
    SELECT fixture_id, 'synthetic_rejection_redacted', moment, rejected_at, decision_code FROM redacted
    RETURNING fixture_id
  )
  SELECT count(*)::integer FROM audited;
$$;

DO $test$
DECLARE
    verify_at constant timestamptz := '2026-12-05 10:00:00+00';
    due_at constant timestamptz := verify_at - interval '90 days';
    changed integer;
BEGIN
    INSERT INTO pg_temp.rejected_retention_fixture
        (fixture_id,status,rejected_at,objection_open,contact_name,contact_email,identification_text,private_reason,decision_code)
    SELECT id,state,date,objection,'Fictitious applicant','applicant@example.test','fake licence note','fake reason with personal data','INCOMPLETE'
      FROM (VALUES ('fixture-boundary','rejected',due_at,false),
                   ('fixture-future','rejected',due_at + interval '1 second',false),
                   ('fixture-open-objection','rejected',due_at - interval '1 day',true),
                   ('fixture-old','rejected',due_at - interval '2 days',false),
                   ('fixture-pending','pending_review',due_at,false),
                   ('fixture-accepted','approved_pending_setup',due_at,false))
      AS cases(id,state,date,objection);

    changed := pg_temp.redact_due_fixtures(verify_at,1);
    IF changed <> 1 OR NOT EXISTS (
        SELECT 1 FROM pg_temp.rejected_retention_fixture
        WHERE fixture_id='fixture-old' AND redacted_at=verify_at
    ) THEN RAISE EXCEPTION 'Bounded batch or stable oldest-first selection failed'; END IF;
    RAISE NOTICE 'PASS: bounded batch starts with the oldest eligible rejected case';

    changed := pg_temp.redact_due_fixtures(verify_at,10);
    IF changed <> 1 OR NOT EXISTS (
        SELECT 1 FROM pg_temp.rejected_retention_fixture
        WHERE fixture_id='fixture-boundary' AND redacted_at=verify_at AND rejected_at=due_at
    ) THEN RAISE EXCEPTION 'Exact 90-day cutoff failed'; END IF;
    IF EXISTS (SELECT 1 FROM pg_temp.rejected_retention_fixture
        WHERE fixture_id IN ('fixture-future','fixture-open-objection','fixture-pending','fixture-accepted')
          AND (redacted_at IS NOT NULL OR contact_email IS NULL)) THEN
        RAISE EXCEPTION 'Unexpired, held or non-rejected cases were modified';
    END IF;
    RAISE NOTICE 'PASS: exact 90-day cutoff; unexpired, open-objection and unrelated cases preserved';

    IF EXISTS (SELECT 1 FROM pg_temp.rejected_retention_fixture WHERE redacted_at IS NOT NULL
        AND (contact_name IS NOT NULL OR contact_email IS NOT NULL
          OR identification_text IS NOT NULL OR private_reason IS NOT NULL)) THEN
        RAISE EXCEPTION 'Identifying fields survived redaction';
    END IF;
    IF (SELECT count(*) FROM pg_temp.rejected_retention_fixture_audit
        WHERE decision_code='INCOMPLETE' AND checked_at=verify_at) <> 2 THEN
        RAISE EXCEPTION 'Redacted decision evidence not preserved';
    END IF;
    RAISE NOTICE 'PASS: identifying fields cleared and only decision metadata kept';

    IF pg_temp.redact_due_fixtures(verify_at,10) <> 0 THEN
        RAISE EXCEPTION 'Repeat cleanup must be idempotent';
    END IF;
    UPDATE pg_temp.rejected_retention_fixture SET objection_open=false
        WHERE fixture_id='fixture-open-objection';
    changed := pg_temp.redact_due_fixtures(verify_at,10);
    IF changed <> 1 OR NOT EXISTS (
        SELECT 1 FROM pg_temp.rejected_retention_fixture
        WHERE fixture_id='fixture-open-objection' AND redacted_at=verify_at AND contact_email IS NULL
    ) THEN RAISE EXCEPTION 'Previously held case not redacted after objection closed'; END IF;
    IF (SELECT count(*) FROM pg_temp.rejected_retention_fixture_audit) <> 3 THEN
        RAISE EXCEPTION 'Duplicate or missing retention evidence';
    END IF;
    RAISE NOTICE 'PASS: repeat is a no-op; already-due case is eligible after objection closes';
END
$test$;

ROLLBACK;
SELECT to_regclass('pg_temp.rejected_retention_fixture') IS NULL AS fixture_removed \gset
\if :fixture_removed
\echo PASS: rehearsal rolled back; no temporary applicant records retained
\else
\echo FAIL: temporary fixture was not removed
SELECT 1 / 0;
\endif
