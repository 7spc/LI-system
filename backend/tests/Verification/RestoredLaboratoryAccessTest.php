<?php

declare(strict_types=1);

namespace Tests\Verification;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class RestoredLaboratoryAccessTest extends TestCase
{
    public function test_fresh_sign_in_on_the_restored_database_has_only_approved_laboratory_access(): void
    {
        self::assertSame('testing', $this->app->environment());
        self::assertSame('li_pilot_restored_test', DB::connection()->getDatabaseName());
        self::assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        $config = config('database.connections.pgsql');
        self::assertSame('127.0.0.1', $config['host']);
        $config['username'] = getenv('TEST_OWNER_USERNAME');
        $config['password'] = getenv('TEST_OWNER_PASSWORD');
        self::assertSame('fixture_admin', $config['username']);
        config(['database.connections.restore_fixture_owner' => $config, 'foundation.web_realm_separation_enabled' => true]);
        $owner = DB::connection('restore_fixture_owner');
        $labs = $owner->table('lab_registration.manager_activation_receipts')->orderBy('activation_path')->get();
        self::assertCount(2, $labs);
        $manager = $owner->table('users')->where('id', $labs[0]->manager_id)->sole();
        self::assertStringEndsWith('@example.test', $manager->email);
        self::assertSame(0, $owner->table('sessions')->count());

        $this->get('/api/v1/auth/me')->assertUnauthorized();
        $csrf = session()->token();
        $this->withCookie(config('session.cookie'), session()->getId())
            ->postJson('/api/v1/auth/login', ['email' => $manager->email, 'password' => 'Fixture only!Testing123'],
                ['X-CSRF-TOKEN' => $csrf])->assertOk()->assertJson(['mfa_enrolled' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get('/api/v1/organizations/'.$labs[0]->organization_id)->assertForbidden();

        $totp = new Google2FA;
        $seed = Crypt::decryptString($manager->mfa_secret);
        $seen = (int) $manager->mfa_last_step;
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $totp->oathTotp($seed, $seen)],
            ['X-CSRF-TOKEN' => session()->token()])->assertUnprocessable();
        $wait = max(0, $seen * 30 - time() + 1);
        self::assertLessThanOrEqual(31, $wait, 'The fixture MFA step is unexpectedly in the future.');
        if ($wait > 0) {
            sleep($wait);
        }
        $step = max($seen + 1, intdiv(time(), 30));
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $totp->oathTotp($seed, $step)],
            ['X-CSRF-TOKEN' => session()->token()])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());

        foreach ($labs as $lab) {
            $this->get('/api/v1/organizations/'.$lab->organization_id)->assertOk()
                ->assertJson(['id' => $lab->organization_id, 'status' => 'active']);
        }
        $this->get('/api/v1/organizations/'.strtolower((string) Str::ulid()))->assertForbidden();
        $this->get('/platform/laboratory-applications')->assertForbidden();
        self::assertSame(2, $owner->table('lab_registration.manager_activation_receipts')->count());
    }
}
