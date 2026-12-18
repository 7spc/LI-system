<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- An activation receipt is revision one. No second copy or legacy backfill.
CREATE FUNCTION lab_registration.term_end(begins timestamptz, period text)
RETURNS timestamptz LANGUAGE sql STABLE STRICT SET search_path = pg_catalog AS $$
    SELECT ((begins AT TIME ZONE 'Asia/Baghdad') +
        CASE period WHEN 'monthly' THEN interval '1 month' WHEN 'yearly' THEN interval '1 year' END)
        AT TIME ZONE 'Asia/Baghdad'
$$;
REVOKE ALL ON FUNCTION lab_registration.term_end(timestamptz,text) FROM PUBLIC;

CREATE TABLE lab_registration.laboratory_renewals (
    application_id lab_registration.ref NOT NULL REFERENCES lab_registration.manager_activation_receipts(application_id),
    revision integer NOT NULL CHECK (revision > 1),
    reviewer_id char(26) NOT NULL REFERENCES public.users(id),
    request_id uuid NOT NULL,
    term text NOT NULL CHECK (term IN ('monthly','yearly')),
    recorded_at timestamptz NOT NULL,
    starts_at timestamptz NOT NULL CHECK (starts_at >= recorded_at),
    ends_at timestamptz NOT NULL CHECK (ends_at > starts_at),
    PRIMARY KEY (application_id, revision),
    UNIQUE (reviewer_id, request_id)
);
REVOKE ALL ON lab_registration.laboratory_renewals FROM PUBLIC;
CREATE TRIGGER laboratory_renewals_immutable BEFORE UPDATE OR DELETE
    ON lab_registration.laboratory_renewals FOR EACH ROW EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
CREATE TRIGGER laboratory_renewals_no_truncate BEFORE TRUNCATE
    ON lab_registration.laboratory_renewals FOR EACH STATEMENT EXECUTE FUNCTION lab_registration.deny_ledger_mutation();
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve subscription history. Use reviewed forward recovery.');
    }
};
