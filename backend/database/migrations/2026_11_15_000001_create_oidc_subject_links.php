<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner-managed mapping of a verified OIDC issuer/subject to an existing user.
 * This is a global identity table, not tenant authorization or user provisioning.
 * The restricted runtime database role receives SELECT only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oidc_subject_links', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('issuer', 512);
            $table->string('subject', 255);
            $table->ulid('user_id');
            $table->unsignedBigInteger('security_version');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['issuer', 'subject'], 'oidc_link_issuer_subject_unique');
            $table->unique(['issuer', 'user_id'], 'oidc_link_issuer_user_unique');
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oidc_subject_links');
    }
};
