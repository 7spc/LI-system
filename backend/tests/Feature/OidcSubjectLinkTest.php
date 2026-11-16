<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Security\KeycloakTrustPolicy;
use App\Security\OidcLocalIdentityResolver;
use App\Security\OidcSubjectLinkRevocation;
use App\Services\IdentityLock;
use App\Services\NativeTenantAccess;
use App\Services\Provisioning;
use DomainException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class OidcSubjectLinkTest extends TestCase
{
    private const ISSUER = 'https://identity.example.test/realms/li';
    private const JWKS = self::ISSUER.'/protocol/openid-connect/certs';
    private const AUDIENCE = 'li-api';

    private mixed $privateKey;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $owner = config('database.connections.pgsql');
        $owner['username'] = getenv('TEST_OWNER_USERNAME') ?: 'postgres';
        $owner['password'] = getenv('TEST_OWNER_PASSWORD') ?: '';
        config(['database.connections.owner' => $owner]);

        $this->privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        if ($this->privateKey === false) {
            throw new RuntimeException('RSA fixture generation failed');
        }
        $details = openssl_pkey_get_details($this->privateKey);
        if (!is_array($details) || !is_array($details['rsa'] ?? null)) {
            throw new RuntimeException('RSA fixture details failed');
        }
        $jwks = ['keys' => [[
            'kid' => 'local-test', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig',
            'n' => self::base64url($details['rsa']['n']),
            'e' => self::base64url($details['rsa']['e']),
        ]]];
        Http::fake([self::JWKS => Http::response($jwks, 200)]);
    }

    private static function base64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function token(string $subject, array $overrides = []): string
    {
        $header = self::base64url(json_encode(['alg' => 'RS256', 'kid' => 'local-test', 'typ' => 'at+jwt'], JSON_THROW_ON_ERROR));
        $payload = self::base64url(json_encode(array_replace([
            'iss' => self::ISSUER, 'aud' => self::AUDIENCE, 'sub' => $subject,
            'iat' => time(), 'exp' => time() + 120,
            'typ' => 'Bearer', 'azp' => 'li-android', 'jti' => 'synthetic-keycloak-test',
        ], $overrides), JSON_THROW_ON_ERROR));
        $input = $header.'.'.$payload;
        if (!openssl_sign($input, $signature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('RSA fixture signing failed');
        }

        return $input.'.'.self::base64url($signature);
    }

    private function user(bool $platform = false): User
    {
        $ownerUser = new User;
        $ownerUser->setConnection('owner');
        $ownerUser->email = Str::lower(Str::random(18)).'@example.test';
        $ownerUser->password = Hash::make('Synthetic!Password123');
        $ownerUser->status = 'active';
        $ownerUser->security_version = 1;
        $ownerUser->email_verified_at = now();
        $ownerUser->save();
        if ($platform) {
            DB::connection('owner')->table('platform_role_assignments')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $ownerUser->id,
                'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::findOrFail($ownerUser->id);
    }

    private function link(User $user): void
    {
        DB::connection('owner')->table('oidc_subject_links')->insert([
            'id' => (string) Str::ulid(), 'issuer' => self::ISSUER, 'subject' => 'keycloak-'.$user->id,
            'user_id' => $user->id, 'security_version' => $user->security_version,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function resolve(string $token): User
    {
        return app(OidcLocalIdentityResolver::class)->resolve(
            $token, new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS, ['li-android', 'li-ios', 'li-desktop']), time(),
        );
    }

    /**
     * Use the existing real provisioning path instead of inserting tenant
     * permissions directly. All identities are synthetic CI fixtures.
     */
    private function provision(User $platform, User $admin): string
    {
        $organization = app(Provisioning::class)->create(
            $platform,
            (string) Str::uuid(),
            'Synthetic native lab',
            $admin->email,
        );
        $out = DB::connection('owner')->table('notification_outbox')
            ->where('organization_id', $organization)->first();
        if ($out === null) {
            throw new RuntimeException('Synthetic provision did not create an invitation');
        }
        $payload = json_decode(Crypt::decryptString($out->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
        app(Provisioning::class)->accept($admin, $organization, $payload['token']);

        return $organization;
    }

    private function nativeRead(User $user, string $organization, array $claims = []): string
    {
        return app(NativeTenantAccess::class)->run(
            $this->token('keycloak-'.$user->id, $claims),
            new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS, ['li-android', 'li-ios', 'li-desktop']),
            time(),
            $organization,
            'organization.read',
            static fn ($db): ?string => $db->table('organizations')->where('id', $organization)->value('id'),
        );
    }

    private function enableNativeReadApi(): void
    {
        config([
            'foundation.native_api_enabled' => true,
            'foundation.native_required_mfa_acr' => 'urn:li:mfa',
            'foundation.native_keycloak_issuer' => self::ISSUER,
            'foundation.native_keycloak_audience' => self::AUDIENCE,
            'foundation.native_keycloak_jwks_url' => self::JWKS,
            'foundation.native_keycloak_clients' => 'li-android,li-ios,li-desktop',
            'foundation.native_jwks_pinned_ip' => '8.8.8.8',
        ]);
    }

    private function mfaToken(User $user, array $claims = []): string
    {
        return $this->token('keycloak-'.$user->id, array_replace([
            'acr' => 'urn:li:mfa',
            'amr' => ['pwd', 'otp'],
        ], $claims));
    }

    public function test_native_http_endpoint_is_off_by_default_and_requires_mfa_configuration(): void
    {
        $platform = $this->user(true);
        $actor = $this->user();
        $org = $this->provision($platform, $actor);
        $this->link($actor);
        $this->getJson('/api/v1/native/organizations/'.$org, [
            'Authorization' => 'Bearer '.$this->mfaToken($actor),
        ])->assertNotFound();

        config(['foundation.native_api_enabled' => true]);
        $this->getJson('/api/v1/native/organizations/'.$org, [
            'Authorization' => 'Bearer '.$this->mfaToken($actor),
        ])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_native_http_requires_signed_mfa_and_disallows_cookie_only_login(): void
    {
        $platform = $this->user(true);
        $actor = $this->user();
        $org = $this->provision($platform, $actor);
        $this->link($actor);
        $this->enableNativeReadApi();

        // A valid session is not an Authorization bearer credential.
        $this->actingAs($actor)->withSession([
            'security_version' => 1,
            'authenticated_at' => time(),
            'mfa_verified' => true,
        ]);
        $this->getJson('/api/v1/native/organizations/'.$org)->assertUnauthorized();

        foreach ([
            $this->token('keycloak-'.$actor->id), // no signed MFA claims
            $this->mfaToken($actor, ['amr' => ['pwd']]),
            $this->mfaToken($actor, ['acr' => '0']),
            $this->mfaToken($actor, ['acr' => 'urn:li:other']),
            $this->mfaToken($actor, ['azp' => 'unapproved-client']),
        ] as $notAllowed) {
            $this->getJson('/api/v1/native/organizations/'.$org, [
                'Authorization' => 'Bearer '.$notAllowed,
            ])->assertUnauthorized();
        }
    }

    public function test_native_http_allows_only_current_tenant_metadata_after_mfa(): void
    {
        $platform = $this->user(true);
        $actor = $this->user();
        $other = $this->user();
        $own = $this->provision($platform, $actor);
        $foreign = $this->provision($platform, $other);
        $this->link($actor);
        $this->enableNativeReadApi();

        $token = $this->mfaToken($actor, [
            'roles' => ['super_admin'],
            'tenant_id' => $foreign,
            'permissions' => ['patient.read'],
        ]);
        $this->getJson('/api/v1/native/organizations/'.$own, [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk()->assertJson([
            'id' => $own,
            'type' => 'laboratory',
            'status' => 'active',
        ])->assertHeader('Cache-Control', 'no-store, private');

        $this->getJson('/api/v1/native/organizations/'.$foreign, [
            'Authorization' => 'Bearer '.$token,
        ])->assertForbidden();
        // One trusted 60-second cache entry is shared across token checks.
        Http::assertSentCount(1);

        $this->getJson('/api/v1/native/organizations/'.$own, [
            'Authorization' => 'Bearer malformed.jwt.token',
        ])->assertUnauthorized();
    }

    public function test_native_http_rejects_unpinned_or_private_key_server_ip_without_network(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $org = $this->provision($operator, $actor);
        $this->link($actor);
        $this->enableNativeReadApi();

        foreach (['', '127.0.0.1', '169.254.169.254', '10.0.0.1', '192.168.1.10', 'not-an-ip'] as $untrusted) {
            config(['foundation.native_jwks_pinned_ip' => $untrusted]);
            $this->getJson('/api/v1/native/organizations/'.$org, [
                'Authorization' => 'Bearer '.$this->mfaToken($actor),
            ])->assertStatus(503);
        }
        Http::assertNothingSent();
    }

    public function test_native_jwks_stream_limit_rejects_oversized_untrusted_body(): void
    {
        $this->enableNativeReadApi();
        Http::fake([self::JWKS => Http::response(str_repeat('X', 70000), 200)]);

        $this->expectException(DomainException::class);
        app(\App\Security\TrustedOidcJwks::class)->fetch(self::JWKS);
    }

    public function test_native_jwks_refuses_redirects_to_untrusted_hosts(): void
    {
        $this->enableNativeReadApi();
        Http::fake([
            self::JWKS => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
        ]);

        $this->expectException(DomainException::class);
        app(\App\Security\TrustedOidcJwks::class)->fetch(self::JWKS);
    }

    public function test_native_http_revocation_and_suspension_deny_immediately(): void
    {
        $platform = $this->user(true);
        $actor = $this->user();
        $org = $this->provision($platform, $actor);
        $this->link($actor);
        $this->enableNativeReadApi();

        $headers = ['Authorization' => 'Bearer '.$this->mfaToken($actor)];
        $this->getJson('/api/v1/native/organizations/'.$org, $headers)->assertOk();
        $link = DB::connection('owner')->table('oidc_subject_links')->where('user_id', $actor->id)->first();
        app(OidcSubjectLinkRevocation::class)->revoke($link->id, $platform);
        $this->getJson('/api/v1/native/organizations/'.$org, $headers)->assertUnauthorized();
    }

    public function test_verified_token_resolves_only_prelinked_local_user(): void
    {
        $user = $this->user();
        $this->link($user);
        $resolved = $this->resolve($this->token('keycloak-'.$user->id, [
            'roles' => ['super_admin'], 'tenant_id' => 'attacker-supplied',
        ]));
        $this->assertSame($user->id, $resolved->id);
        $this->assertSame('active', $resolved->status);

        $this->expectException(DomainException::class);
        $this->resolve($this->token('unlinked-subject'));
    }

    public function test_revoked_subject_link_is_denied(): void
    {
        $user = $this->user();
        $this->link($user);
        DB::connection('owner')->table('oidc_subject_links')->where('user_id', $user->id)->update(['revoked_at' => now()]);
        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-'.$user->id));
    }

    public function test_disabled_local_user_and_rotated_security_version_are_denied(): void
    {
        $user = $this->user();
        $this->link($user);
        DB::connection('owner')->table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        try {
            $this->resolve($this->token('keycloak-'.$user->id));
            $this->fail('Suspended user accepted');
        } catch (DomainException $expected) {
            $this->assertNotEmpty($expected->getMessage());
        }

        DB::connection('owner')->table('users')->where('id', $user->id)->update(['status' => 'active', 'security_version' => 2]);
        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-'.$user->id));
    }

    public function test_native_identity_never_resolves_platform_super_admin(): void
    {
        $user = $this->user(true);
        $this->link($user);
        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-'.$user->id));
    }

    public function test_token_must_match_trusted_issuer_and_audience(): void
    {
        $user = $this->user();
        $this->link($user);
        foreach ([
            ['iss' => 'https://attacker.example/realms/li'],
            ['aud' => 'other-api'],
            ['azp' => 'unapproved-native-client'],
            ['azp' => null],
            ['typ' => 'ID'],
            ['typ' => 'Refresh'],
            ['typ' => null],
            ['jti' => null],
            ['client_id' => 'another-client'],
        ] as $invalidClaims) {
            try {
                $this->resolve($this->token('keycloak-'.$user->id, $invalidClaims));
                $this->fail('Untrusted token accepted');
            } catch (DomainException $expected) {
                $this->assertNotEmpty($expected->getMessage());
            }
        }
    }

    public function test_owner_revocation_invalidates_local_user_sessions_and_writes_audit(): void
    {
        $user = $this->user();
        $operator = $this->user(true);
        $this->link($user);
        $link = DB::connection('owner')->table('oidc_subject_links')->where('user_id', $user->id)->first();

        $this->assertSame($user->id, $this->resolve($this->token('keycloak-'.$user->id))->id);
        // Use a real Laravel login rather than a test-only authenticated guard.
        $this->withSession(['_token' => 'synthetic-csrf-token']);
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Synthetic!Password123',
        ], ['X-CSRF-TOKEN' => 'synthetic-csrf-token'])->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk();

        $service = app(OidcSubjectLinkRevocation::class);
        $this->assertTrue($service->revoke($link->id, $operator));
        $this->assertFalse($service->revoke($link->id, $operator));
        $this->assertSame(2, (int) $user->fresh()->security_version);
        $this->assertNotNull(DB::connection('owner')->table('oidc_subject_links')->where('id', $link->id)->value('revoked_at'));
        $this->assertSame(1, DB::connection('owner')->table('audit_events')
            ->where('event', 'oidc.subject_unlinked')
            ->where('actor_id', $operator->id)
            ->where('target_id', $user->id)->count());

        // The actual next HTTP request reloads the current identity guard.
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-'.$user->id));
    }

    public function test_tenant_user_cannot_revoke_an_oidc_subject_link(): void
    {
        $user = $this->user();
        $tenantUser = $this->user();
        $this->link($user);
        $link = DB::connection('owner')->table('oidc_subject_links')->where('user_id', $user->id)->first();

        try {
            app(OidcSubjectLinkRevocation::class)->revoke($link->id, $tenantUser);
            $this->fail('Non-platform operator revoked OIDC link');
        } catch (DomainException $expected) {
            $this->assertSame(1, (int) $user->fresh()->security_version);
            $this->assertNull(DB::connection('owner')->table('oidc_subject_links')->where('id', $link->id)->value('revoked_at'));
            $this->assertSame($user->id, $this->resolve($this->token('keycloak-'.$user->id))->id);
        }
    }

    public function test_stale_super_admin_identity_cannot_revoke_an_oidc_link(): void
    {
        $user = $this->user();
        $operator = $this->user(true);
        $this->link($user);
        $link = DB::connection('owner')->table('oidc_subject_links')->where('user_id', $user->id)->first();
        DB::connection('owner')->table('users')->where('id', $operator->id)->update(['security_version' => 2]);

        $this->expectException(DomainException::class);
        app(OidcSubjectLinkRevocation::class)->revoke($link->id, $operator);
    }

    public function test_subject_link_uniqueness_blocks_rebinding_other_users(): void
    {
        $user = $this->user();
        $other = $this->user();
        $this->link($user);
        $this->expectException(QueryException::class);
        DB::connection('owner')->table('oidc_subject_links')->insert([
            'id' => (string) Str::ulid(),
            'issuer' => self::ISSUER,
            'subject' => 'keycloak-'.$user->id,
            'user_id' => $other->id,
            'security_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_runtime_role_cannot_change_existing_oidc_link(): void
    {
        $user = $this->user();
        $this->link($user);
        $this->expectException(QueryException::class);
        DB::table('oidc_subject_links')->where('user_id', $user->id)->update(['revoked_at' => now()]);
    }

    public function test_client_allowlist_must_be_configured_before_any_jwks_fetch(): void
    {
        $user = $this->user();
        $this->link($user);
        try {
            app(OidcLocalIdentityResolver::class)->resolve(
                $this->token('keycloak-'.$user->id),
                new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS),
                time(),
            );
            $this->fail('Unconfigured native client allowlist was accepted');
        } catch (DomainException $expected) {
            $this->assertNotEmpty($expected->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_second_approved_native_client_is_accepted(): void
    {
        $user = $this->user();
        $this->link($user);
        $token = $this->token('keycloak-'.$user->id, ['azp' => 'li-ios']);
        $this->assertSame($user->id, $this->resolve($token)->id);
    }


    public function test_native_tenant_operation_reads_only_its_authorized_organization(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $otherActor = $this->user();
        $own = $this->provision($operator, $actor);
        $foreign = $this->provision($operator, $otherActor);
        $this->link($actor);

        $this->assertSame($own, $this->nativeRead($actor, $own, [
            'roles' => ['super_admin', 'organization_admin'],
            'tenant_id' => $foreign,
            'organization_id' => $foreign,
            'permissions' => ['patient.read'],
        ]));
        try {
            $this->nativeRead($actor, $foreign, ['tenant_id' => $foreign]);
            $this->fail('Native token bypassed cross-tenant authorization');
        } catch (HttpException $denied) {
            $this->assertSame(403, $denied->getStatusCode());
        }
    }

    public function test_native_tenant_cannot_use_token_roles_to_get_unassigned_permission(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $organization = $this->provision($operator, $actor);
        $this->link($actor);
        $executed = false;

        try {
            app(NativeTenantAccess::class)->run(
                $this->token('keycloak-'.$actor->id, [
                    'roles' => ['super_admin'],
                    'permissions' => ['patient.read'],
                ]),
                new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS, ['li-android']),
                time(),
                $organization,
                'patient.read',
                function () use (&$executed): void {
                    $executed = true;
                },
            );
            $this->fail('Native token claim granted a missing local permission');
        } catch (HttpException $denied) {
            $this->assertSame(403, $denied->getStatusCode());
            $this->assertFalse($executed);
        }
    }

    public function test_native_tenant_denies_disabled_module_and_suspended_membership(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $organization = $this->provision($operator, $actor);
        $this->link($actor);
        $this->assertSame($organization, $this->nativeRead($actor, $organization));

        DB::connection('owner')->table('organization_modules')
            ->where('organization_id', $organization)->update(['status' => 'disabled']);
        try {
            $this->nativeRead($actor, $organization);
            $this->fail('Disabled module granted native tenant access');
        } catch (HttpException $denied) {
            $this->assertSame(403, $denied->getStatusCode());
        }
        DB::connection('owner')->table('organization_modules')
            ->where('organization_id', $organization)->update(['status' => 'enabled']);
        DB::connection('owner')->table('organization_memberships')
            ->where('organization_id', $organization)
            ->where('user_id', $actor->id)->update(['status' => 'suspended']);
        try {
            $this->nativeRead($actor, $organization);
            $this->fail('Suspended membership granted native tenant access');
        } catch (HttpException $denied) {
            $this->assertSame(403, $denied->getStatusCode());
        }
    }

    public function test_native_tenant_revocation_invalidates_access_without_callback_execution(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $organization = $this->provision($operator, $actor);
        $this->link($actor);
        $this->assertSame($organization, $this->nativeRead($actor, $organization));
        $link = DB::connection('owner')->table('oidc_subject_links')
            ->where('user_id', $actor->id)->first();
        $this->assertTrue(app(OidcSubjectLinkRevocation::class)->revoke($link->id, $operator));

        $executed = false;
        try {
            app(NativeTenantAccess::class)->run(
                $this->token('keycloak-'.$actor->id),
                new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS, ['li-android']),
                time(),
                $organization,
                'organization.read',
                function () use (&$executed): void {
                    $executed = true;
                },
            );
            $this->fail('Revoked OIDC link granted native tenant access');
        } catch (DomainException $denied) {
            $this->assertFalse($executed);
            $this->assertSame(2, (int) $actor->fresh()->security_version);
        }
    }

    public function test_native_tenant_rejects_new_platform_role_and_does_not_leak_tenant_context(): void
    {
        $operator = $this->user(true);
        $actor = $this->user();
        $organization = $this->provision($operator, $actor);
        $this->link($actor);
        $this->assertSame($organization, $this->nativeRead($actor, $organization));

        DB::connection('owner')->table('platform_role_assignments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $actor->id,
            'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $this->nativeRead($actor, $organization);
            $this->fail('Platform Super Admin accepted on native identity path');
        } catch (DomainException $denied) {
            $this->assertNotEmpty($denied->getMessage());
        }
        $tenant = DB::selectOne("SELECT current_setting('li.organization_id', true) AS organization_id");
        $this->assertContains($tenant->organization_id, [null, '']);
    }

    public function test_shared_identity_lock_serializes_with_owner_revocation_exclusive_lock(): void
    {
        $actor = $this->user();
        $runtime = DB::connection();
        $owner = DB::connection('owner');

        $runtime->beginTransaction();
        try {
            IdentityLock::check($actor); // Existing tenant authorization lock.
            $owner->beginTransaction();
            try {
                // This independent PostgreSQL connection cannot take the
                // revocation service's exclusive user lock until the active
                // authorized operation finishes. Keep the test bounded.
                $owner->statement("SET LOCAL lock_timeout = '250ms'");
                try {
                    $owner->table('users')->where('id', $actor->id)->lockForUpdate()->first();
                    $this->fail('Revocation lock unexpectedly bypassed active authorization');
                } catch (QueryException $blocked) {
                    $this->assertStringContainsString('lock timeout', strtolower($blocked->getMessage()));
                }
            } finally {
                $owner->rollBack();
            }
        } finally {
            $runtime->rollBack();
        }
    }

    public function test_runtime_role_cannot_insert_oidc_subject_mapping(): void
    {
        $user = $this->user();
        $this->expectException(QueryException::class);
        DB::table('oidc_subject_links')->insert([
            'id' => (string) Str::ulid(), 'issuer' => self::ISSUER,
            'subject' => 'runtime-should-not-link', 'user_id' => $user->id,
            'security_version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
