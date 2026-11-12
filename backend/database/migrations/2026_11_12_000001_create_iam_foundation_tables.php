<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proposed PostgreSQL IAM schema baseline. Requires Laravel application bootstrap, PostgreSQL integration tests and approved tenant RLS design. This migration does not enable RLS; do not deploy with PHI until runtime roles, FORCE RLS and policies are implemented and tested.
 * No patient/clinical tables are created here.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('status', 24)->default('active');
            $t->unsignedBigInteger('security_version')->default(1);
            $t->timestamps();
        });
        Schema::create('organizations', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('type', 32);
            $t->string('display_name', 200);
            $t->string('status', 32)->default('pending_activation');
            $t->unsignedBigInteger('policy_version')->default(1);
            $t->timestamps();
            $t->index(['status', 'type']);
        });
        Schema::create('organization_memberships', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id');
            $t->ulid('user_id');
            $t->string('status', 24)->default('invited');
            $t->unsignedBigInteger('authz_version')->default(1);
            $t->timestamps();
            $t->unique(['organization_id', 'user_id']);
            $t->unique(['organization_id', 'id']);
            $t->index(['user_id', 'status']);
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('organization_modules', function (Blueprint $t): void {
            $t->ulid('organization_id');
            $t->string('module_key', 48);
            $t->string('status', 24)->default('disabled');
            $t->timestamps();
            $t->primary(['organization_id', 'module_key']);
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });
        Schema::create('branches', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id');
            $t->string('name', 160);
            $t->string('status', 24)->default('active');
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });
        Schema::create('membership_branch_access', function (Blueprint $t): void {
            $t->ulid('organization_id');
            $t->ulid('membership_id');
            $t->ulid('branch_id');
            $t->primary(['organization_id', 'membership_id', 'branch_id'], 'membership_branch_pk');
            $t->foreign(['organization_id', 'membership_id'], 'membership_branch_membership_fk')
                ->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $t->foreign(['organization_id', 'branch_id'], 'membership_branch_branch_fk')
                ->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
        });
        Schema::create('roles', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id')->nullable();
            $t->string('key', 100);
            $t->boolean('delegable')->default(false);
            $t->timestamps();
            $t->unique(['organization_id', 'key']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });
        Schema::create('permissions', function (Blueprint $t): void {
            $t->string('key', 120)->primary();
            $t->string('sensitivity', 24)->default('standard');
        });
        Schema::create('role_permissions', function (Blueprint $t): void {
            $t->ulid('role_id');
            $t->string('permission_key', 120);
            $t->primary(['role_id', 'permission_key']);
            $t->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
            $t->foreign('permission_key')->references('key')->on('permissions')->restrictOnDelete();
        });
        Schema::create('role_assignments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id');
            $t->ulid('membership_id');
            $t->ulid('role_id');
            $t->ulid('branch_id')->nullable();
            $t->string('module_key', 48)->nullable();
            $t->ulid('granted_by_user_id');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'membership_id', 'revoked_at'], 'role_assignment_lookup');
            $t->foreign(['organization_id', 'membership_id'], 'role_assignment_membership_fk')
                ->references(['organization_id', 'id'])->on('organization_memberships')->restrictOnDelete();
            $t->foreign(['organization_id', 'branch_id'], 'role_assignment_branch_fk')
                ->references(['organization_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
            $t->foreign('granted_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('platform_role_assignments', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('user_id');
            $t->string('role_key', 100);
            $t->ulid('granted_by_user_id')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'role_key', 'revoked_at']);
            $t->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $t->foreign('granted_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('organization_invitations', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id');
            $t->ulid('invited_by_user_id');
            $t->string('recipient_hash', 64);
            $t->string('token_hash', 64)->unique();
            $t->string('role_key', 100);
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index(['organization_id', 'recipient_hash', 'expires_at'], 'invitation_lookup');
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('invited_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach ([
            'organization_invitations', 'platform_role_assignments', 'role_assignments',
            'role_permissions', 'permissions', 'roles', 'membership_branch_access',
            'branches', 'organization_modules', 'organization_memberships',
            'organizations', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
