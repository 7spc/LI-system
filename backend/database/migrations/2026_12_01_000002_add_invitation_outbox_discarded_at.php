<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_outbox', function (Blueprint $table): void {
            $table->timestamp('discarded_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve terminal invitation delivery state during rollback.');
    }
};
