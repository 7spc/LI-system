<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE lab_registration.web_intakes ADD COLUMN sealed_profile text
    CHECK (octet_length(sealed_profile) BETWEEN 32 AND 6000000);

CREATE FUNCTION lab_registration.profile_review(actor text, version bigint, epoch bigint, target text, audit_id text)
RETURNS TABLE (review_revision bigint, evidence_complete boolean, duplicate_held boolean,
               needs_invalidation boolean, laboratory_name varchar, request_id text, sealed_profile text)
LANGUAGE sql SECURITY DEFINER SET search_path = pg_catalog AS $$
    SELECT review.*, intake.request_id::text, intake.sealed_profile
    FROM lab_registration.web_review(actor, version, epoch, target, audit_id) AS review
    LEFT JOIN lab_registration.web_intakes intake ON intake.application_id = target::lab_registration.ref
$$;
REVOKE ALL ON FUNCTION lab_registration.profile_review(text, bigint, bigint, text, text) FROM PUBLIC;
SQL);
    }
};
