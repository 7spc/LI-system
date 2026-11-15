<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Security\KeycloakTrustPolicy;
use App\Security\OidcLocalIdentityResolver;
use DomainException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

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
        $ownerUser->email = Str::random(18).'@example.test';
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

    private function link(User $user, string $subject = 'keycloak-user'): void
    {
        DB::connection('owner')->table('oidc_subject_links')->insert([
            'id' => (string) Str::ulid(), 'issuer' => self::ISSUER, 'subject' => $subject,
            'user_id' => $user->id, 'security_version' => $user->security_version,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function resolve(string $token): User
    {
        return app(OidcLocalIdentityResolver::class)->resolve(
            $token, new KeycloakTrustPolicy(self::ISSUER, self::AUDIENCE, self::JWKS), time(),
        );
    }

    public function test_verified_token_resolves_only_prelinked_local_user(): void
    {
        $user = $this->user();
        $this->link($user);
        $resolved = $this->resolve($this->token('keycloak-user', [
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
        $this->resolve($this->token('keycloak-user'));
    }

    public function test_disabled_local_user_and_rotated_security_version_are_denied(): void
    {
        $user = $this->user();
        $this->link($user);
        DB::connection('owner')->table('users')->where('id', $user->id)->update(['status' => 'suspended']);
        try {
            $this->resolve($this->token('keycloak-user'));
            $this->fail('Suspended user accepted');
        } catch (DomainException $expected) {
            $this->assertNotEmpty($expected->getMessage());
        }

        DB::connection('owner')->table('users')->where('id', $user->id)->update(['status' => 'active', 'security_version' => 2]);
        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-user'));
    }

    public function test_native_identity_never_resolves_platform_super_admin(): void
    {
        $user = $this->user(true);
        $this->link($user);
        $this->expectException(DomainException::class);
        $this->resolve($this->token('keycloak-user'));
    }

    public function test_token_must_match_trusted_issuer_and_audience(): void
    {
        $user = $this->user();
        $this->link($user);
        foreach ([
            ['iss' => 'https://attacker.example/realms/li'],
            ['aud' => 'other-api'],
        ] as $invalidClaims) {
            try {
                $this->resolve($this->token('keycloak-user', $invalidClaims));
                $this->fail('Untrusted token accepted');
            } catch (DomainException $expected) {
                $this->assertNotEmpty($expected->getMessage());
            }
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
