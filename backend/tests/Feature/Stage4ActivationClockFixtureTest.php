<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;

/** PostgreSQL acceptance rehearsal only: temporary tables, no routes, IAM users or mail. */
final class Stage4ActivationClockFixtureTest extends TestCase
{
    private const PASSWORD = 'Synthetic!ApplicantSetup15';

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('li_test', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        $this->assertSame('li_app', config('database.connections.pgsql.username'));
        DB::unprepared(<<<'SQL'
CREATE TEMP TABLE stage4_activation_fixture (
    id char(26) PRIMARY KEY, state text NOT NULL, selected_plan text NOT NULL,
    term text NOT NULL CHECK (term IN ('monthly','yearly')),
    bootstrap_digest char(64) UNIQUE, setup_digest char(64) UNIQUE,
    expires_at timestamptz NOT NULL, password_hash text, factor_ciphertext text,
    activated_at timestamptz
);
CREATE TEMP TABLE stage4_subscription_fixture (
    application_id char(26) PRIMARY KEY,
    plan text NOT NULL, term text NOT NULL, effective_from timestamptz NOT NULL,
    effective_until timestamptz NOT NULL, CHECK (effective_until > effective_from)
);
SQL);
    }

    /** Model the verified Stage 5 decision and one-use setup proof, not a live issuer. */
    private function approvedRow(string $state, string $term, CarbonImmutable $expiry): array
    {
        $id = (string) Str::ulid();
        $proof = bin2hex(random_bytes(32));
        DB::table('stage4_activation_fixture')->insert([
            'id'=>$id,'state'=>$state,'selected_plan'=>'gold-test','term'=>$term,
            'bootstrap_digest'=>hash('sha256',$proof),'expires_at'=>$expiry,
        ]);

        return [$id, $proof];
    }

    private function exchange(string $id, string $proof, CarbonImmutable $now): ?string
    {
        $handle = bin2hex(random_bytes(32));
        $changed = DB::table('stage4_activation_fixture')->where('id',$id)->where('state','approved_pending_setup')
            ->where('bootstrap_digest',hash('sha256',$proof))->where('expires_at','>',$now)
            ->update(['bootstrap_digest'=>null,'setup_digest'=>hash('sha256',$handle)]);

        return $changed === 1 ? $handle : null;
    }

    private function prepareFactor(string $id, string $handle, CarbonImmutable $at): ?string
    {
        $factor = (new Google2FA)->generateSecretKey(32);
        $changed = DB::table('stage4_activation_fixture')->where('id',$id)->where('state','approved_pending_setup')
            ->where('setup_digest',hash('sha256',$handle))->where('expires_at','>',$at)->whereNull('factor_ciphertext')
            ->update(['password_hash'=>Hash::make(self::PASSWORD),'factor_ciphertext'=>Crypt::encryptString($factor)]);

        return $changed === 1 ? $factor : null;
    }

    private function activate(string $id, string $handle, string $password, string $code, CarbonImmutable $now): bool
    {
        return DB::transaction(static function () use ($id, $handle, $password, $code, $now): bool {
            $query = DB::table('stage4_activation_fixture')->where('id',$id)->where('state','approved_pending_setup')
                ->where('setup_digest',hash('sha256',$handle))->where('expires_at','>',$now);
            $row = (clone $query)->lockForUpdate()->first();
            if ($row === null || $row->password_hash === null || $row->factor_ciphertext === null
                || preg_match('/^[0-9]{6}$/D', $code) !== 1 || !Hash::check($password,$row->password_hash)
                || !(new Google2FA)->verifyKey(Crypt::decryptString($row->factor_ciphertext),$code,0)) {
                return false;
            }
            $query->update(['state'=>'active','activated_at'=>$now,'setup_digest'=>null,
                'password_hash'=>null,'factor_ciphertext'=>null]);
            // Use non-boundary sample dates in both cases. Billing boundary and
            // month-end conventions require separate product and runtime review.
            $until = $row->term === 'monthly' ? $now->addMonthNoOverflow() : $now->addYearNoOverflow();
            DB::table('stage4_subscription_fixture')->insert([
                'application_id'=>$id,'plan'=>$row->selected_plan,'term'=>$row->term,
                'effective_from'=>$now,'effective_until'=>$until,
            ]);

            return true;
        });
    }

    public static function terms(): array
    {
        return ['monthly'=>['monthly','2027-01-05'], 'annual'=>['yearly','2027-12-05']];
    }

    #[DataProvider('terms')]
    public function test_stage4_activation_clock_respects_password_mfa_and_replay(string $term, string $end): void
    {
        $day = CarbonImmutable::parse('2026-12-05T09:00:00Z');
        $starts = $day->addMinutes(8);
        [$id,$proof] = $this->approvedRow('approved_pending_setup',$term,$day->addMinutes(20));
        [$rejected,$rejectedProof] = $this->approvedRow('rejected',$term,$day->addMinutes(20));
        [$expired,$oldProof] = $this->approvedRow('approved_pending_setup',$term,$day);
        $counts = static fn () => [DB::table('users')->count(), DB::table('platform_role_assignments')->count()];
        $original = $counts();
        $entitlements = DB::table('stage4_subscription_fixture');
        $this->assertSame(0, (clone $entitlements)->count());
        $this->assertNull($this->exchange($rejected,$rejectedProof,$day));
        $this->assertNull($this->exchange($expired,$oldProof,$day));
        $this->assertNull($this->exchange($id,$rejectedProof,$day));
        $handle = $this->exchange($id,$proof,$day);
        $this->assertNotNull($handle);
        $this->assertNull($this->exchange($id,$proof,$day));
        $this->assertFalse($this->activate($id,$handle,self::PASSWORD,'',$day));
        $factor = $this->prepareFactor($id,$handle,$day);
        $this->assertNotNull($factor);
        $this->assertNull($this->prepareFactor($id,$handle,$day));
        $this->assertFalse($this->activate($id,$handle,self::PASSWORD,'',$starts));
        $this->assertSame(0, (clone $entitlements)->count());
        $this->assertFalse($this->activate($id,$handle,self::PASSWORD,'',$day->addMinutes(21)));
        $totp = (new Google2FA)->getCurrentOtp($factor);
        $this->assertFalse($this->activate($id,$handle,'Synthetic!WrongPassword09',$totp,$starts));
        $this->assertSame(0, (clone $entitlements)->count());
        $this->assertTrue($this->activate($id,$handle,self::PASSWORD,$totp,$starts));
        $this->assertFalse($this->activate($id,$handle,self::PASSWORD,$totp,$starts->addMinute()));
        $this->assertSame(1, (clone $entitlements)->count());
        $record = (clone $entitlements)->where('application_id',$id)->sole();
        $this->assertSame('gold-test',$record->plan);
        $this->assertSame($term,$record->term);
        $this->assertSame($starts->toIso8601String(),CarbonImmutable::parse($record->effective_from)->toIso8601String());
        $this->assertSame($end,CarbonImmutable::parse($record->effective_until)->toDateString());
        $activated = DB::table('stage4_activation_fixture')->where('id',$id)->sole();
        $this->assertSame('active',$activated->state);
        $this->assertNull($activated->setup_digest);
        $this->assertNull($activated->password_hash);
        $this->assertNull($activated->factor_ciphertext);
        $this->assertSame($original,$counts());
    }
}
