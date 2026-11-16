<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Security\TrustedOidcJwks;
use DomainException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class TrustedOidcJwksTest extends TestCase
{
    private const JWKS = 'https://identity.example.test/realms/li/protocol/openid-connect/certs';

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
        config([
            'foundation.native_api_enabled' => true,
            'foundation.native_keycloak_jwks_url' => self::JWKS,
            'foundation.native_jwks_pinned_ip' => '8.8.8.8',
        ]);
    }

    public function test_valid_jwks_response_is_cached_for_multiple_requests(): void
    {
        $keys = ['keys' => [[
            'kid' => 'synthetic-key-id',
            'kty' => 'RSA',
            'n' => 'synthetic',
            'e' => 'AQAB',
        ]]];
        Http::fake([self::JWKS => Http::response($keys, 200)]);
        $fetcher = app(TrustedOidcJwks::class);

        $this->assertSame($keys, $fetcher->fetch(self::JWKS));
        $this->assertSame($keys, $fetcher->fetch(self::JWKS));
        Http::assertSentCount(1);
    }

    public function test_oversized_response_is_not_accepted_or_cached(): void
    {
        Http::fake([self::JWKS => Http::response(str_repeat('X', 70000), 200)]);
        $this->expectException(DomainException::class);
        app(TrustedOidcJwks::class)->fetch(self::JWKS);
    }

    public function test_redirects_are_rejected_without_following_untrusted_url(): void
    {
        Http::fake([
            self::JWKS => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
        ]);
        $this->expectException(DomainException::class);
        app(TrustedOidcJwks::class)->fetch(self::JWKS);
    }

    public function test_malformed_json_is_rejected(): void
    {
        Http::fake([self::JWKS => Http::response('{not-valid', 200)]);
        $this->expectException(DomainException::class);
        app(TrustedOidcJwks::class)->fetch(self::JWKS);
    }

    public function test_private_or_unconfigured_pin_rejects_before_network(): void
    {
        Http::fake();
        foreach (['', '127.0.0.1', '10.0.0.1', '169.254.169.254'] as $invalidIp) {
            config(['foundation.native_jwks_pinned_ip' => $invalidIp]);
            try {
                app(TrustedOidcJwks::class)->fetch(self::JWKS);
                $this->fail('Unsafe JWKS IP pin accepted');
            } catch (DomainException $expected) {
                $this->assertNotEmpty($expected->getMessage());
            }
        }
        Http::assertNothingSent();
    }
}
