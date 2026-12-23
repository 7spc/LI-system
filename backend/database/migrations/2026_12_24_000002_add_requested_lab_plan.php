<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE lab_registration.web_intakes
    ADD COLUMN requested_tier text,
    ADD COLUMN requested_term text,
    ADD COLUMN requested_slots integer,
    ADD CONSTRAINT valid_requested_plan CHECK (
        num_nonnulls(requested_tier, requested_term, requested_slots) = 0 OR
        (num_nonnulls(requested_tier, requested_term, requested_slots) = 3
         AND requested_tier IN ('bronze','silver','gold','platinum','diamond')
         AND requested_term IN ('monthly','yearly') AND requested_slots > 0)
    );
SQL);
    }
};
