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
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('PostgreSQL is required.');
        }
        Schema::table('users', function (Blueprint $t): void {
            $t->string('email', 254)->nullable()->unique();
            $t->string('password')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->rememberToken();
            $t->text('mfa_secret')->nullable();
            $t->text('mfa_pending_secret')->nullable();
            $t->timestamp('mfa_confirmed_at')->nullable();
            $t->bigInteger('mfa_last_step')->default(0);
            $t->jsonb('recovery_codes')->nullable();
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_normalized CHECK (email = lower(email))');
        Schema::create('password_reset_tokens', function (Blueprint $t): void {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t): void {
            $t->string('id')->primary();
            $t->ulid('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->text('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $t): void {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $t): void {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
        Schema::table('role_assignments', function (Blueprint $t): void {
            $t->foreign(['organization_id', 'role_id'], 'role_assignment_tenant_role_fk')->references(['organization_id', 'id'])->on('roles')->restrictOnDelete();
        });
        Schema::create('audit_events', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('actor_id')->nullable();
            $t->ulid('organization_id')->nullable();
            $t->string('event', 80);
            $t->ulid('target_id')->nullable();
            $t->timestampTz('created_at')->useCurrent();
        });
        Schema::create('recovery_requests', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->text('encrypted_email');
            $t->integer('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('created_at');
            $t->index('available_at');
        });
        Schema::create('notification_outbox', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->ulid('organization_id');
            $t->text('encrypted_payload');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['sent_at', 'available_at']);
        });
        Schema::create('provisioning_requests', function (Blueprint $t): void {
            $t->ulid('actor_id');
            $t->uuid('request_key');
            $t->string('payload_hash', 64);
            $t->ulid('organization_id');
            $t->primary(['actor_id', 'request_key']);
        });
        foreach (['organization_memberships', 'organization_modules', 'branches', 'membership_branch_access', 'roles', 'role_assignments', 'organization_invitations', 'notification_outbox'] as $table) {
            DB::statement("ALTER TABLE $table ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE $table FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_scope ON $table USING (organization_id = NULLIF(current_setting('li.organization_id',true),'')::char(26)) WITH CHECK (organization_id = NULLIF(current_setting('li.organization_id',true),'')::char(26))");
        }
        DB::statement('ALTER TABLE organizations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE organizations FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_scope ON organizations USING (id = NULLIF(current_setting('li.organization_id',true),'')::char(26)) WITH CHECK (id = NULLIF(current_setting('li.organization_id',true),'')::char(26))");
        DB::statement('ALTER TABLE role_permissions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE role_permissions FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY tenant_scope ON role_permissions USING (EXISTS (SELECT 1 FROM roles WHERE roles.id = role_permissions.role_id)) WITH CHECK (EXISTS (SELECT 1 FROM roles WHERE roles.id = role_permissions.role_id))');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION reject_audit_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Audit events are append only'; END $$;
CREATE TRIGGER audit_append_only BEFORE UPDATE OR DELETE OR TRUNCATE ON audit_events FOR EACH STATEMENT EXECUTE FUNCTION reject_audit_mutation();
SQL);
        DB::table('permissions')->insert(array_map(fn ($key) => ['key' => $key], ['organization.read', 'staff.invite', 'staff.revoke']));
    }

    public function down(): void
    {
        throw new RuntimeException('Identity migration is forward-only. Restore/recovery requires a reviewed plan.');
    }
};
