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
CREATE TABLE lab_registration.initial_email_recipients (
    application_id lab_registration.ref PRIMARY KEY REFERENCES lab_registration.approval_cases (application_id),
    governorate_id char(26) NOT NULL,
    district_id char(26) NOT NULL,
    subdistrict_id char(26) NOT NULL,
    encrypted_recipient text NOT NULL CHECK (octet_length(encrypted_recipient) BETWEEN 1 AND 4096),
    FOREIGN KEY (governorate_id, district_id) REFERENCES public.districts (governorate_id, id),
    FOREIGN KEY (district_id, subdistrict_id) REFERENCES public.subdistricts (district_id, id)
);

ALTER TABLE lab_registration.initial_email_challenges
    ADD COLUMN issuance_count smallint NOT NULL DEFAULT 0 CHECK (issuance_count BETWEEN 0 AND 3),
    ADD COLUMN delivery_started_at timestamptz,
    ADD COLUMN delivery_recorded_at timestamptz,
    ADD COLUMN sealed_delivery text CHECK (octet_length(sealed_delivery) BETWEEN 1 AND 4096),
    ADD CHECK (sealed_delivery IS NULL OR (confirmed_at IS NULL AND issuance_count > 0)),
    ADD CHECK (delivery_started_at IS NULL OR delivery_started_at >= issued_at),
    ADD CHECK (delivery_recorded_at IS NULL OR (delivery_started_at IS NOT NULL
        AND delivery_recorded_at >= delivery_started_at AND sealed_delivery IS NULL));

-- Clearing the envelope must share the proof/evidence transaction.
CREATE FUNCTION lab_registration.erase_confirmed_delivery() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog AS $$
BEGIN
    IF NEW.confirmed_at IS NOT NULL THEN
        NEW.sealed_delivery := NULL;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER erase_confirmed_delivery BEFORE UPDATE OF confirmed_at
    ON lab_registration.initial_email_challenges
    FOR EACH ROW EXECUTE FUNCTION lab_registration.erase_confirmed_delivery();

REVOKE ALL ON lab_registration.initial_email_recipients FROM PUBLIC;
REVOKE ALL ON FUNCTION lab_registration.erase_confirmed_delivery() FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Registration evidence is forward-only; use reviewed recovery.');
    }
};
