<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep historical rows. Their issuance-time version cannot be reconstructed.
        DB::statement('ALTER TABLE organization_invitations ADD COLUMN inviter_security_version bigint CHECK (inviter_security_version > 0)');
    }

    public function down(): void
    {
        throw new RuntimeException('Invitation issuer binding is forward-only.');
    }
};
