<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_outbox', function (Blueprint $table): void {
            $table->string('delivery_reference', 32)->nullable();
        });
        DB::statement(<<<'SQL'
            CREATE INDEX notification_outbox_held_delivery_idx
            ON notification_outbox (organization_id, delivery_started_at, id)
            WHERE delivery_started_at IS NOT NULL AND sent_at IS NULL AND discarded_at IS NULL
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve invitation delivery evidence during rollback.');
    }
};
