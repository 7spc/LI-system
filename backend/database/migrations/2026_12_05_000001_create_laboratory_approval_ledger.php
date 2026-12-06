<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('PostgreSQL is required.');
        }

        DB::unprepared(<<<'SQL'
CREATE SCHEMA lab_registration;
REVOKE ALL ON SCHEMA lab_registration FROM PUBLIC;

-- Store only stable opaque references. The future registration adapter must
-- resolve and verify them; a target ID is not an active organization.
CREATE DOMAIN lab_registration.ref AS varchar(26)
    CHECK (VALUE COLLATE "C" ~ '^[0-7][0-9A-HJKMNP-TV-Z]{25}$');

CREATE TABLE lab_registration.approval_cases (
    application_id lab_registration.ref PRIMARY KEY,
    target_organization_id lab_registration.ref NOT NULL UNIQUE,
    existing_manager_id lab_registration.ref,
    first_organization_id lab_registration.ref,
    CHECK ((existing_manager_id IS NULL) = (first_organization_id IS NULL)),
    CHECK (first_organization_id IS NULL OR first_organization_id <> target_organization_id)
);

-- Each decision is also its own audit record. There is no state-changing
-- approval row that can commit without the actor and server decision time.
CREATE TABLE lab_registration.approval_decisions (
    application_id lab_registration.ref NOT NULL
        REFERENCES lab_registration.approval_cases (application_id),
    revision bigint NOT NULL CHECK (revision > 0),
    operation_id lab_registration.ref NOT NULL UNIQUE,
    reviewer_id lab_registration.ref NOT NULL,
    event text NOT NULL CHECK (event IN ('approved', 'invalidated')),
    tier text,
    term text,
    decided_at timestamptz NOT NULL,
    PRIMARY KEY (application_id, revision),
    CHECK (
        (event = 'approved' AND tier IS NOT NULL AND term IS NOT NULL
            AND tier IN ('bronze', 'silver', 'gold', 'platinum', 'diamond')
            AND term IN ('monthly', 'yearly'))
        OR (event = 'invalidated' AND tier IS NULL AND term IS NULL)
    )
);

CREATE FUNCTION lab_registration.deny_ledger_mutation() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
BEGIN
    RAISE EXCEPTION 'The approval ledger is append-only' USING ERRCODE = '23514';
END;
$$;

CREATE TRIGGER approval_cases_immutable
BEFORE UPDATE OR DELETE ON lab_registration.approval_cases
FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE TRIGGER approval_cases_no_truncate
BEFORE TRUNCATE ON lab_registration.approval_cases
FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE TRIGGER approval_decisions_immutable
BEFORE UPDATE OR DELETE ON lab_registration.approval_decisions
FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE TRIGGER approval_decisions_no_truncate
BEFORE TRUNCATE ON lab_registration.approval_decisions
FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();

CREATE FUNCTION lab_registration.guard_decision_append() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
DECLARE
    prior_revision bigint;
    prior_event text;
BEGIN
    PERFORM 1 FROM lab_registration.approval_cases
        WHERE application_id = NEW.application_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Approval case does not exist' USING ERRCODE = '23503';
    END IF;

    SELECT revision, event INTO prior_revision, prior_event
        FROM lab_registration.approval_decisions
        WHERE application_id = NEW.application_id ORDER BY revision DESC LIMIT 1;

    IF NEW.revision <> COALESCE(prior_revision, 0) + 1
        OR NEW.event IS DISTINCT FROM (CASE WHEN prior_event = 'approved'
            THEN 'invalidated' ELSE 'approved' END)
    THEN
        RAISE EXCEPTION 'Unexpected approval revision or transition' USING ERRCODE = '23514';
    END IF;

    NEW.decided_at := clock_timestamp();
    RETURN NEW;
END;
$$;

CREATE TRIGGER approval_decisions_append
BEFORE INSERT ON lab_registration.approval_decisions
FOR EACH ROW EXECUTE FUNCTION lab_registration.guard_decision_append();

-- Report the latest event, including invalidation: do not search backwards
-- for a still-approved row. Not an authorization interface.
CREATE VIEW lab_registration.current_decisions AS
SELECT DISTINCT ON (application_id)
    application_id, revision, operation_id, reviewer_id, event, tier, term, decided_at
FROM lab_registration.approval_decisions
ORDER BY application_id, revision DESC;

REVOKE ALL ON ALL TABLES IN SCHEMA lab_registration FROM PUBLIC;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA lab_registration FROM PUBLIC;
REVOKE ALL ON DOMAIN lab_registration.ref FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Laboratory approval history is forward-only; use reviewed recovery.');
    }
};
