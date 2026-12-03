<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

final class WebLoginEpochTest extends TestCase
{
    private const PASSWORD = 'Synthetic!Password123';

    private ?Connection $owner = null;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('li_test', DB::connection()->getDatabaseName());
        $owner = config('database.connections.pgsql');
        $owner['username'] = getenv('TEST_OWNER_USERNAME') ?: 'postgres';
        $owner['password'] = getenv('TEST_OWNER_PASSWORD') ?: '';
        config(['database.connections.owner' => $owner, 'foundation.web_realm_separation_enabled' => false]);
        $this->owner = DB::connection('owner');
        $this->setDatabaseMode('legacy');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->owner !== null) {
                $this->setDatabaseMode('legacy');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function setDatabaseMode(string $mode): void
    {
        $this->owner->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', $mode)
            ->update(['mode' => $mode, 'epoch' => DB::raw('epoch + 1')]);
    }

    private function newUser(): User
    {
        $user = new User;
        $user->setConnection('owner');
        $user->email = Str::lower(Str::random(16)).'@example.test';
        $user->password = Hash::make(self::PASSWORD);
        $user->status = 'active';
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    private function login(User $user): TestResponse
    {
        return $this->withSession(['_token' => 'synthetic-csrf-token'])->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => self::PASSWORD,
        ], ['X-CSRF-TOKEN' => 'synthetic-csrf-token']);
    }

    public function test_sign_in_requires_renewal_after_a_normal_mode_round_trip(): void
    {
        $user = $this->newUser();
        $this->login($user)->assertOk();
        $epoch = (int) session()->get('web_login_epoch');
        $this->assertGreaterThan(0, $epoch);
        $this->getJson('/api/v1/auth/me')->assertOk();

        // Normal deployment and rollback as the owner, with no browser requests during either transition.
        $this->setDatabaseMode('separated');
        config(['foundation.web_realm_separation_enabled' => true]);
        $this->setDatabaseMode('legacy');
        config(['foundation.web_realm_separation_enabled' => false]);

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->login($user)->assertOk();
        $this->assertSame((string) ($epoch + 2), session()->get('web_login_epoch'));
        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->setDatabaseMode('separated');
        config(['foundation.web_realm_separation_enabled' => true]);
        $this->login($user)->assertOk();
        $separatedEpoch = (int) session()->get('web_login_epoch');
        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->setDatabaseMode('legacy');
        config(['foundation.web_realm_separation_enabled' => false]);
        $this->setDatabaseMode('separated');
        config(['foundation.web_realm_separation_enabled' => true]);

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->login($user)->assertOk();
        $this->assertSame((string) ($separatedEpoch + 2), session()->get('web_login_epoch'));
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_runtime_waits_for_matching_database_mode_and_rejects_old_unstamped_sessions(): void
    {
        $user = $this->newUser();
        config(['foundation.web_realm_separation_enabled' => true]);
        $this->login($user)->assertStatus(503);
        $this->assertNull(session()->get('web_login_epoch'));

        $this->setDatabaseMode('separated');
        $this->login($user)->assertOk();
        $this->assertSame('organization', session()->get('web_login_realm'));
        $this->getJson('/api/v1/auth/me')->assertOk();
        session()->forget('web_login_epoch');
        session()->save();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
