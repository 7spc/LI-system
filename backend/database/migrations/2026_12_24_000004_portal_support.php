<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.portal_support (
 id lab_registration.ref PRIMARY KEY,
 payload text NOT NULL CHECK (octet_length(payload) BETWEEN 32 AND 16384),
 received timestamptz NOT NULL DEFAULT clock_timestamp()
);
REVOKE ALL ON lab_registration.portal_support FROM PUBLIC;
CREATE FUNCTION lab_registration.support_inbox(actor text, ver bigint, epoch bigint, older text)
RETURNS TABLE(id text,payload text,received timestamptz)
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 PERFORM lab_registration.fence_laboratory_reviewer(actor,ver,epoch);
 RETURN QUERY SELECT t.id::text,t.payload,t.received FROM lab_registration.portal_support t
 WHERE older IS NULL OR t.id<older::lab_registration.ref ORDER BY t.id DESC LIMIT 21;
END $$;
REVOKE ALL ON FUNCTION lab_registration.support_inbox(text,bigint,bigint,text) FROM PUBLIC;
SQL);
    }
};
