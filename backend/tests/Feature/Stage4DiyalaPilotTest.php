<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\IdentityLock;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use PHPUnit\Framework\Attributes\DataProvider;

/** Isolated HTTP/DB proof of concept. Routes below never exist in the application. */
final class Stage4DiyalaPilotTest extends TestCase
{
    private const PREFIX = '/_verification/diyala-lab-pilot';
    private const URL = 'https://mop.gov.iq/archives/36762';
    private const PASSWORD = 'Synthetic!OwnerPilot09';
    private const EMAIL = 'lab-stage4@example.test';

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private const LOCATION = [
        'governorate_id' => '01KB0000000000000000000006',
        'district_id' => '01KB0000000000000000000201',
        'subdistrict_id' => '01KB0000000000000000000202',
    ];

    private static function pilotGeographyQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('subdistricts as s')->join('districts as d', 's.district_id', '=', 'd.id')
            ->join('governorates as g', 'd.governorate_id', '=', 'g.id')->where('g.country_id', 'IQ')
            ->where('g.id', self::LOCATION['governorate_id'])->where('g.code', 'LI-IQ-DIYALA')
            ->where('d.id', self::LOCATION['district_id'])->where('d.code', 'LI-IQ-DIYALA-JALAWLA')
            ->where('s.id', self::LOCATION['subdistrict_id'])->where('s.code', 'LI-IQ-DIYALA-SAADIYA');
    }

    /** @return array{governorate_id:string,district_id:string,subdistrict_id:string} */
    private function seedGeography(): array
    {
        $owner = DB::connection('owner');
        $chain = self::LOCATION;
        // Reuse the IDs and app codes already proposed in geography PR #52.
        // This disposable fixture neither overwrites nor backfills any row.
        $owner->transaction(static function () use ($owner, $chain): void {
            $owner->table('countries')->insertOrIgnore(['id' => 'IQ', 'name_ar' => 'العراق', 'name_en' => 'Iraq', 'source_ref' => self::URL]);
            $owner->table('governorates')->insertOrIgnore(['id' => $chain['governorate_id'], 'country_id' => 'IQ', 'code' => 'LI-IQ-DIYALA',
                'name_ar' => 'ديالى', 'name_en' => 'Diyala', 'source_ref' => self::URL]);
            $owner->table('districts')->insertOrIgnore(['id' => $chain['district_id'], 'governorate_id' => $chain['governorate_id'],
                'code' => 'LI-IQ-DIYALA-JALAWLA', 'name_ar' => 'جلولاء', 'name_en' => 'Jalawla', 'source_ref' => self::URL.'; 21101']);
            $owner->table('subdistricts')->insertOrIgnore(['id' => $chain['subdistrict_id'], 'district_id' => $chain['district_id'],
                'code' => 'LI-IQ-DIYALA-SAADIYA', 'name_ar' => 'السعدية', 'name_en' => 'Al-Saadiya', 'source_ref' => self::URL.'; 21102']);
        });
        // A conflicting identity or relationship must stop the rehearsal.
        $this->assertTrue(self::pilotGeographyQuery()->exists());

        return $chain;
    }

    private function postWithCsrf(string $path, array $data): TestResponse
    {
        return $this->withSession(['_token' => 'synthetic-stage4-csrf'])->postJson(
            $path, $data, ['X-CSRF-TOKEN' => 'synthetic-stage4-csrf'],
        );
    }

    private function installTestRoutes(array $chain): void
    {
        $this->app['view']->addNamespace('stage4-fixture', __DIR__.'/../Support/stage4');
        Route::middleware(['web'])->get(self::PREFIX.'/apply', static function () {
            $place = self::pilotGeographyQuery()->first([
                'g.id as governorate_id','g.name_ar as governorate',
                'd.id as district_id','d.name_ar as district',
                's.id as subdistrict_id','s.name_ar as subdistrict',
            ]);
            // No fallback to arbitrary addresses when the pilot reference is missing.
            abort_unless($place !== null, 503);

            return response()->view('stage4-fixture::apply', ['place'=>$place])->header('Cache-Control','no-store, private');
        });
        Route::middleware(['web'])->get(self::PREFIX.'/received', static fn () => response()
            ->view('stage4-fixture::received')->header('Cache-Control','no-store, private'));
        Route::middleware(['web'])->post(self::PREFIX.'/apply', function (Request $request) use ($chain) {
            $data = $request->validate([
                'name' => 'required|string|max:160', 'contact_name' => 'required|string|max:160',
                'email' => 'required|in:'.self::EMAIL, 'governorate_id' => 'required|ulid',
                'district_id' => 'required|ulid', 'subdistrict_id' => 'required|ulid',
            ]);
            abort_unless(!array_diff_key($request->except('_token'), $data), 422);
            abort_unless(self::pilotGeographyQuery()
                ->where('g.id', $data['governorate_id'])->where('d.id', $data['district_id'])
                ->where('s.id', $data['subdistrict_id'])->exists(), 422);
            $id = (string) Str::ulid();
            $proof = bin2hex(random_bytes(32));
            $saved = DB::table('stage4_diyala_proof_fixture')->insertOrIgnore([
                'id' => $id, 'email' => $data['email'], 'lab_name' => $data['name'], 'contact_name' => $data['contact_name'],
                ...$chain, 'digest' => hash('sha256', $proof), 'expires_at' => now()->addMinutes(10),
                'state' => 'awaiting_email',
            ]);
            if ($saved === 1) {
                Mail::mailer('array')->raw($proof, static fn (Message $message) => $message->to(self::EMAIL)->subject('Synthetic proof'));
            }

            return $request->expectsJson() ? response()->json(['received' => true], 202)
                : redirect(self::PREFIX.'/received', 303);
        });
        Route::middleware(['web'])->post(self::PREFIX.'/confirm', function (Request $request) {
            $data = $request->validate(['proof' => 'required|string|size:64']);
            $changed = DB::table('stage4_diyala_proof_fixture')
                ->where('digest', hash('sha256', $data['proof']))->where('state', 'awaiting_email')
                ->where('expires_at', '>', now())->update(['state' => 'pending_review', 'digest' => null]);
            abort_unless($changed === 1, 422);

            return response()->noContent();
        });
        // Compose only the actual protected dashboard in this PHPUnit process.
        View::composer('platform-dashboard', static function ($view): void {
            $view->with('stage4PilotApplications', DB::table('stage4_diyala_proof_fixture as a')
                ->join('subdistricts as s','a.subdistrict_id','=','s.id')
                ->join('districts as d','s.district_id','=','d.id')
                ->join('governorates as g','d.governorate_id','=','g.id')
                ->whereIn('a.state',['pending_review','duplicate_review'])->orderBy('a.id')->limit(50)
                ->get(['a.id','a.lab_name','a.state','s.name_ar as subdistrict','d.name_ar as district','g.name_ar as governorate']));
        });
        Route::middleware(['web','identity', \App\Http\Middleware\RequireWebRealm::class.':platform', 'mfa'])->group(static function (): void {
            Route::get(self::PREFIX.'/review/{id}', static function (string $id) {
                $application = DB::table('stage4_diyala_proof_fixture')->where('id', $id)
                    ->first(['id', 'lab_name', 'state', 'decision_reason', 'plan', 'term']);
                abort_unless($application !== null && $application->state !== 'awaiting_email', 404);

                return response()->view('stage4-fixture::review', ['application'=>$application])->header('Cache-Control', 'no-store, private');
            })->whereUlid('id');
            Route::post(self::PREFIX.'/review/{id}', static function (Request $request, string $id) {
                $session = $request->session();
                abort_unless((int) $session->get('step_up_at', 0) > 0
                    && time() - (int) $session->get('step_up_at') <= config('foundation.step_up_seconds'), 403);
                $inputs = $request->validate([
                    'decision'=>'required|in:approve,reject',
                    'licence_verified'=>'required_if:decision,approve|in:yes|prohibited_if:decision,reject',
                    'authority_verified'=>'required_if:decision,approve|in:yes|prohibited_if:decision,reject',
                    'issuer'=>'required_if:decision,approve|in:issuer-test-a,issuer-test-b|prohibited_if:decision,reject',
                    'licence_reference'=>'required_if:decision,approve|string|max:80|prohibited_if:decision,reject',
                    'authority_reference'=>'required_if:decision,approve|string|max:80|prohibited_if:decision,reject',
                    'plan'=>'required_if:decision,approve|in:gold-test|prohibited_if:decision,reject',
                    'term'=>'required_if:decision,approve|in:monthly,yearly|prohibited_if:decision,reject',
                    'reason'=>'required_if:decision,reject|string|max:240|prohibited_if:decision,approve',
                ]);
                $accepted = $inputs['decision'] === 'approve';
                DB::transaction(static function () use ($request, $id, $inputs, $accepted): void {
                    $actor = $request->user();
                    abort_unless($actor instanceof User, 403);
                    IdentityLock::check($actor);
                    abort_unless(WebLoginRealm::allows($actor, WebLoginRealm::PLATFORM), 403);
                    $duplicate = false;
                    if ($accepted) {
                        // Serialize the fixture decisions for the same stable issuer
                        // and exact verified reference; applicant ULIDs stay distinct.
                        $pair = json_encode([$inputs['issuer'],$inputs['licence_reference']], JSON_THROW_ON_ERROR);
                        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['stage4-fixture:'.$pair]);
                        $duplicate = DB::table('stage4_diyala_proof_fixture')->where('id','<>',$id)
                            ->where('state','approved_pending_setup')->where('issuer',$inputs['issuer'])
                            ->where('licence_reference',$inputs['licence_reference'])->exists();
                    }
                    $state = $duplicate ? 'duplicate_review' : ($accepted ? 'approved_pending_setup' : 'rejected');
                    $changed = DB::table('stage4_diyala_proof_fixture')->where('id', $id)->where('state', 'pending_review')
                        ->update(['state' => $state, 'decided_by' => $duplicate ? null : $actor->id,
                            'decided_at'=>$duplicate ? null : now(), 'held_at'=>$duplicate ? now() : null,
                            'plan'=>$duplicate ? null : ($inputs['plan'] ?? null), 'term'=>$duplicate ? null : ($inputs['term'] ?? null),
                            'issuer'=>$inputs['issuer'] ?? null, 'licence_reference'=>$inputs['licence_reference'] ?? null,
                            'authority_reference'=>$inputs['authority_reference'] ?? null,
                            'decision_reason'=>$inputs['reason'] ?? null]);
                    abort_unless($changed === 1, 409);
                    Audit::record($duplicate ? 'registration.fixture.duplicate_held' : 'registration.fixture.decision', $actor->id, null, $id);
                });

                return $request->expectsJson() ? response()->noContent() : redirect(self::PREFIX.'/review/'.$id, 303);
            })->whereUlid('id');
        });
    }

    public static function decisions(): array
    {
        return [
            'approval remains pending setup' => ['approve', 'approved_pending_setup', 'مقبول بانتظار التفعيل'],
            'rejection records its reason' => ['reject', 'rejected', 'مرفوض'],
        ];
    }

    #[DataProvider('decisions')]
    public function test_verified_diyala_application_appears_once_in_protected_queue(string $decision, string $expectedState, string $expectedLabel): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('li_test', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        $this->assertSame('li_app', config('database.connections.pgsql.username'));
        $this->assertSame('array', config('mail.default'));
        $owner = config('database.connections.pgsql');
        $owner['username'] = getenv('TEST_OWNER_USERNAME');
        $owner['password'] = getenv('TEST_OWNER_PASSWORD');
        config(['database.connections.owner'=>$owner, 'foundation.web_realm_separation_enabled'=>true,
            'mail.from.address'=>'sender@example.test']);
        $trusted = DB::connection('owner');
        $trusted->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
            ->update(['mode'=>'separated', 'epoch'=>DB::raw('epoch + 1')]);
        Cache::flush();
        $chain = $this->seedGeography();
        DB::unprepared(<<<'SQL'
CREATE TEMP TABLE stage4_diyala_proof_fixture (
    id char(26) PRIMARY KEY, email text NOT NULL UNIQUE, lab_name text NOT NULL,
    contact_name text NOT NULL, governorate_id char(26) NOT NULL,
    district_id char(26) NOT NULL, subdistrict_id char(26) NOT NULL,
    digest char(64) UNIQUE, expires_at timestamptz NOT NULL,
    state text NOT NULL CHECK (state IN ('awaiting_email','pending_review','duplicate_review','approved_pending_setup','rejected')),
    decided_by char(26), decided_at timestamptz, held_at timestamptz,
    plan text, term text, decision_reason text, issuer text, licence_reference text, authority_reference text
);
CREATE UNIQUE INDEX stage4_fixture_approved_unique
ON stage4_diyala_proof_fixture (issuer, licence_reference) WHERE state = 'approved_pending_setup'
SQL);
        $this->installTestRoutes($chain);
        try {
            $counts = fn () => [$trusted->table('users')->count(), $trusted->table('organizations')->count(),
                $trusted->table('organization_memberships')->count()];
            $operator = new User;
            $operator->setConnection('owner');
            $operator->email = 'pilot-op-'.Str::lower(Str::random(12)).'@example.test';
            $operator->password = Hash::make(self::PASSWORD);
            $operator->status = 'active';
            $operator->email_verified_at = now();
            $operator->mfa_secret = Crypt::encryptString((new Google2FA)->generateSecretKey(32));
            $operator->mfa_confirmed_at = now();
            $backup = bin2hex(random_bytes(16));
            $secondCode = bin2hex(random_bytes(16));
            $operator->recovery_codes = [hash('sha256', $backup), hash('sha256', $secondCode)];
            $operator->save();
            $trusted->table('platform_role_assignments')->insert([
                'id'=>(string) Str::ulid(), 'user_id'=>$operator->id, 'role_key'=>'super_admin',
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
            $before = $counts();
            $input = ['name'=>'مختبر اختبار جلولاء', 'contact_name'=>'مقدّم تجريبي', 'email'=>self::EMAIL, ...$chain];

            $this->getJson('/platform/dashboard')->assertUnauthorized();
            $this->postWithCsrf(self::PREFIX.'/apply', [...$input, 'district_id'=>(string) Str::ulid()])->assertUnprocessable();
            $this->get(self::PREFIX.'/apply')->assertOk()->assertHeader('Cache-Control','no-store, private')
                ->assertSee('ديالى')->assertSee('جلولاء')->assertSee('السعدية')
                ->assertSee($chain['subdistrict_id'])->assertDontSee('رقم الإجازة');
            // Submit like a browser form and keep the same response on retry.
            $this->withSession(['_token'=>'synthetic-stage4-csrf'])->post(self::PREFIX.'/apply',
                [...$input,'_token'=>'synthetic-stage4-csrf'])->assertStatus(303)->assertRedirect(self::PREFIX.'/received');
            $this->get(self::PREFIX.'/received')->assertOk()->assertSee('استلمنا طلبك')->assertDontSee(self::EMAIL);
            $this->postWithCsrf(self::PREFIX.'/apply', $input)->assertStatus(202);
            $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
            $this->assertCount(1, $transport->messages());
            $proof = $transport->messages()->last()->getOriginalMessage()->getTextBody();

            $this->postWithCsrf('/api/v1/platform/auth/login', ['email'=>$operator->email,'password'=>self::PASSWORD])->assertOk();
            $this->getJson('/platform/dashboard')->assertForbidden();
            $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code'=>$backup])->assertNoContent();
            $this->get('/platform/dashboard')->assertOk()->assertDontSee($input['name']);
            $this->postWithCsrf('/api/v1/auth/logout', [])->assertNoContent();

            $this->postWithCsrf(self::PREFIX.'/confirm', ['proof'=>$proof])->assertNoContent();
            $this->postWithCsrf(self::PREFIX.'/confirm', ['proof'=>$proof])->assertUnprocessable();

            $this->postWithCsrf('/api/v1/platform/auth/login', ['email'=>$operator->email,'password'=>self::PASSWORD])->assertOk();
            $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code'=>$secondCode])->assertNoContent();
            $page = $this->get('/platform/dashboard')->assertOk()->assertSee($input['name'])->assertSee('بانتظار المراجعة')
                ->assertSee('السعدية')->assertDontSee(self::EMAIL)->assertDontSee($input['contact_name']);
            $this->assertSame(1, substr_count((string) $page->getContent(), $input['name']));
            $id = (string) DB::table('stage4_diyala_proof_fixture')->value('id');
            $reviewPath = self::PREFIX.'/review/'.$id;
            $this->get($reviewPath)->assertOk()->assertHeader('Cache-Control','no-store, private')
                ->assertSee('تأكيد البريد')->assertSee('رفض الطلب');
            $this->postJson($reviewPath, ['decision'=>$decision])->assertStatus(419);
            $this->postWithCsrf($reviewPath, ['decision'=>$decision])->assertUnprocessable();
            $payload = $decision === 'approve' ? [
                'decision'=>'approve', 'licence_verified'=>'yes', 'authority_verified'=>'yes', 'plan'=>'gold-test', 'term'=>'monthly',
                'issuer'=>'issuer-test-a', 'licence_reference'=>'TEST-LICENCE', 'authority_reference'=>'TEST-DELEGATION',
            ] : ['decision'=>'reject', 'reason'=>'بيانات الاختبار غير كافية'];
            $this->withSession(['step_up_at'=>time()-999]);
            $this->postWithCsrf($reviewPath, $payload)->assertForbidden();
            $this->withSession(['step_up_at'=>time()]);
            $this->postWithCsrf($reviewPath, $payload)->assertNoContent();
            $this->postWithCsrf($reviewPath, $payload)->assertConflict();

            $final = DB::table('stage4_diyala_proof_fixture')->where('id',$id)->first();
            $this->assertSame($expectedState, $final->state);
            $this->assertSame($operator->id, $final->decided_by);
            $this->assertNotNull($final->decided_at);
            $this->assertSame($payload['reason'] ?? null, $final->decision_reason);
            $this->assertSame($payload['term'] ?? null, $final->term);
            $this->assertSame($payload['issuer'] ?? null, $final->issuer);
            $this->assertSame($payload['licence_reference'] ?? null, $final->licence_reference);
            $this->assertSame($payload['authority_reference'] ?? null, $final->authority_reference);
            $this->assertSame(1, $trusted->table('audit_events')->where('event','registration.fixture.decision')
                ->where('target_id',$id)->where('actor_id',$operator->id)->count());
            $this->get($reviewPath)->assertOk()->assertSee($expectedLabel);
            $this->get('/platform/dashboard')->assertOk()->assertDontSee($input['name']);
            if ($decision === 'approve') {
                $insertPending = static function (string $label) use ($chain): string {
                    $newId = (string) Str::ulid();
                    DB::table('stage4_diyala_proof_fixture')->insert([
                        'id'=>$newId, 'email'=>Str::lower(Str::random(12)).'@example.test',
                        'lab_name'=>$label, 'contact_name'=>'مقدّم اصطناعي',
                        ...$chain, 'expires_at'=>now()->addMinutes(10), 'state'=>'pending_review',
                    ]);

                    return $newId;
                };
                $duplicateId = $insertPending('طلب مكرر تجريبي');
                $duplicatePath = self::PREFIX.'/review/'.$duplicateId;
                $this->postWithCsrf($duplicatePath, $payload)->assertNoContent();
                $held = DB::table('stage4_diyala_proof_fixture')->where('id',$duplicateId)->sole();
                $this->assertSame('duplicate_review',$held->state);
                $this->assertNotNull($held->held_at);
                $this->assertNull($held->decided_at);
                $this->assertNull($held->plan);
                $this->assertEquals($final, DB::table('stage4_diyala_proof_fixture')->where('id',$id)->sole());
                $this->assertSame(1,$trusted->table('audit_events')->where('event','registration.fixture.duplicate_held')
                    ->where('target_id',$duplicateId)->where('actor_id',$operator->id)->count());
                $this->get('/platform/dashboard')->assertOk()->assertSee('طلب مكرر تجريبي')->assertSee('معلّق للمراجعة اليدوية');
                $this->get($duplicatePath)->assertOk()->assertSee('معلّق للمراجعة اليدوية')->assertDontSee('رفض الطلب');
                $this->postWithCsrf($duplicatePath, $payload)->assertConflict();

                $otherIssuerId = $insertPending('إجازة من جهة ثانية');
                $this->postWithCsrf(self::PREFIX.'/review/'.$otherIssuerId,[...$payload,'issuer'=>'issuer-test-b'])->assertNoContent();
                $this->assertSame('approved_pending_setup', DB::table('stage4_diyala_proof_fixture')->where('id',$otherIssuerId)->value('state'));
                $otherLicenceId = $insertPending('رقم إجازة مختلف');
                $this->postWithCsrf(self::PREFIX.'/review/'.$otherLicenceId,[...$payload,'licence_reference'=>'TEST-OTHER'])->assertNoContent();
                $this->assertSame('approved_pending_setup', DB::table('stage4_diyala_proof_fixture')->where('id',$otherLicenceId)->value('state'));
            }
            $this->assertSame($before, $counts());
        } finally {
            $trusted->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'legacy')
                ->update(['mode'=>'legacy', 'epoch'=>DB::raw('epoch + 1')]);
        }
    }
}
