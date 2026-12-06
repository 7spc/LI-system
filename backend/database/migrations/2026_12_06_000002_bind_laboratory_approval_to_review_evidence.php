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
-- Do not invent evidence for earlier decisions. Those rows remain auditable
-- and cannot qualify for the current reviewed-approval projection.
ALTER TABLE lab_registration.approval_decisions
    ADD COLUMN evidence_revision bigint,
    ADD CONSTRAINT approval_review_evidence_fk FOREIGN KEY (application_id, evidence_revision)
        REFERENCES lab_registration.review_evidence (application_id, revision);

CREATE OR REPLACE FUNCTION lab_registration.guard_decision_append() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
DECLARE
    prior_revision bigint;
    prior_event text;
    prior_evidence_revision bigint;
    evidence lab_registration.review_evidence%ROWTYPE;
BEGIN
    -- Reads after waiting on the case lock must see the winning transaction.
    -- A transaction-wide older snapshot is not an accepted writer context.
    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION 'Approval requires read committed isolation' USING ERRCODE = '25000';
    END IF;

    PERFORM 1 FROM lab_registration.approval_cases
        WHERE application_id = NEW.application_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Approval case does not exist' USING ERRCODE = '23503';
    END IF;

    SELECT revision, event, evidence_revision INTO prior_revision, prior_event, prior_evidence_revision
        FROM lab_registration.approval_decisions
        WHERE application_id = NEW.application_id ORDER BY revision DESC LIMIT 1;

    IF NEW.revision <> COALESCE(prior_revision, 0) + 1
        OR NEW.event IS DISTINCT FROM (CASE WHEN prior_event = 'approved'
            THEN 'invalidated' ELSE 'approved' END)
    THEN
        RAISE EXCEPTION 'Unexpected approval revision or transition' USING ERRCODE = '23514';
    END IF;

    IF NEW.event = 'approved' THEN
        SELECT e.* INTO evidence FROM lab_registration.review_evidence e
            WHERE e.application_id = NEW.application_id ORDER BY e.revision DESC LIMIT 1;
        IF NOT FOUND OR NEW.evidence_revision IS NULL
            OR NEW.evidence_revision IS DISTINCT FROM evidence.revision
            OR evidence.state <> 'submitted'
            OR evidence.licence_check_ref IS NULL
            OR evidence.authority_check_ref IS NULL
            OR evidence.duplicate_state <> 'clear'
        THEN
            RAISE EXCEPTION 'Current complete registration evidence is required' USING ERRCODE = '23514';
        END IF;
    ELSE
        IF NEW.evidence_revision IS NOT NULL AND NEW.evidence_revision IS DISTINCT FROM prior_evidence_revision THEN
            RAISE EXCEPTION 'Invalidation must refer to the preceding approval' USING ERRCODE = '23514';
        END IF;
        NEW.evidence_revision := prior_evidence_revision;
    END IF;

    NEW.decided_at := clock_timestamp();
    RETURN NEW;
END;
$$;

CREATE OR REPLACE VIEW lab_registration.current_decisions AS
SELECT DISTINCT ON (application_id)
    application_id, revision, operation_id, reviewer_id, event, tier, term, decided_at, evidence_revision
FROM lab_registration.approval_decisions
ORDER BY application_id, revision DESC;

-- Read-only, private diagnostic. Both sides resolve the latest row before
-- filtering; older eligible decisions and evidence never surface here.
CREATE VIEW lab_registration.current_reviewed_approvals AS
SELECT d.application_id, d.revision AS approval_revision, d.evidence_revision, d.tier, d.term
FROM lab_registration.current_decisions d
JOIN lab_registration.current_review_evidence e
    ON e.application_id = d.application_id AND e.revision = d.evidence_revision
WHERE d.event = 'approved' AND e.evidence_complete;

REVOKE ALL ON FUNCTION lab_registration.guard_decision_append() FROM PUBLIC;
REVOKE ALL ON lab_registration.approval_decisions, lab_registration.current_decisions,
    lab_registration.current_reviewed_approvals FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Approval evidence linkage is forward-only; use reviewed recovery.');
    }
};
