<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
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
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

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

    /** @return array{governorate_id:string,district_id:string,subdistrict_id:string} */
    private function seedGeography(): array
    {
        $owner = DB::connection('owner');
        $gov = (string) Str::ulid();
        $district = (string) Str::ulid();
        $subdistrict = (string) Str::ulid();
        $owner->table('countries')->insertOrIgnore(['id' => 'IQ', 'name_ar' => 'العراق', 'name_en' => 'Iraq', 'source_ref' => self::URL]);
        $owner->table('governorates')->insert(['id' => $gov, 'country_id' => 'IQ', 'code' => 'PILOT-'.substr($gov, -12),
            'name_ar' => 'ديالى', 'name_en' => 'Diyala', 'source_ref' => self::URL]);
        $owner->table('districts')->insert(['id' => $district, 'governorate_id' => $gov, 'code' => '21101',
            'name_ar' => 'جلولاء', 'name_en' => 'Jalawla', 'source_ref' => self::URL]);
        $owner->table('subdistricts')->insert(['id' => $subdistrict, 'district_id' => $district, 'code' => '21102',
            'name_ar' => 'السعدية', 'name_en' => 'Al-Saadiya', 'source_ref' => self::URL]);

        return ['governorate_id' => $gov, 'district_id' => $district, 'subdistrict_id' => $subdistrict];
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
        Route::middleware(['web'])->post(self::PREFIX.'/apply', function (Request $request) use ($chain) {
            $data = $request->validate([
                'name' => 'required|string|max:160', 'contact_name' => 'required|string|max:160',
                'email' => 'required|in:'.self::EMAIL, 'governorate_id' => 'required|ulid',
                'district_id' => 'required|ulid', 'subdistrict_id' => 'required|ulid',
            ]);
            abort_unless(!array_diff_key($request->except('_token'), $data), 422);
            abort_unless(DB::table('subdistricts as s')->join('districts as d', 's.district_id', '=', 'd.id')
                ->join('governorates as g','d.governorate_id','=','g.id')->where('g.country_id', 'IQ')
                ->where('g.id', $data['governorate_id'])->where('d.id', $data['district_id'])
                ->where('s.id', $data['subdistrict_id'])->exists()
                && $data['subdistrict_id'] === $chain['subdistrict_id'], 422);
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

            return response()->json(['received' => true], 202);
        });
        Route::middleware(['web'])->post(self::PREFIX.'/confirm', function (Request $request) {
            $data = $request->validate(['proof' => 'required|string|size:64']);
            $changed = DB::table('stage4_diyala_proof_fixture')
                ->where('digest', hash('sha256', $data['proof']))->where('state', 'awaiting_email')
                ->where('expires_at', '>', now())->update(['state' => 'pending_review', 'digest' => null]);
            abort_unless($changed === 1, 422);

            return response()->noContent();
        });
        Route::middleware(['web','identity', 'App\\Http\\Middleware\\RequireWebRealm:platform', 'mfa'])
            ->get(self::PREFIX.'/queue', function () {
                $rows = DB::table('stage4_diyala_proof_fixture as a')->join('subdistricts as s','a.subdistrict_id','=','s.id')
                    ->join('districts as d','s.district_id','=','d.id')->join('governorates as g','d.governorate_id','=','g.id')
                    ->where('a.state','pending_review')->orderBy('a.id')->limit(50)
                    ->get(['a.lab_name','s.name_ar as subdistrict','d.name_ar as district','g.name_ar as governorate']);

                return response()->view('stage4-fixture::queue', ['applications'=>$rows])->header('Cache-Control', 'no-store, private');
            });
    }

    public function test_verified_diyala_application_appears_once_in_protected_queue(): void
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
        DB::statement(<<<'SQL'
CREATE TEMP TABLE stage4_diyala_proof_fixture (
    id char(26) PRIMARY KEY, email text NOT NULL UNIQUE, lab_name text NOT NULL,
    contact_name text NOT NULL, governorate_id char(26) NOT NULL,
    district_id char(26) NOT NULL, subdistrict_id char(26) NOT NULL,
    digest char(64) UNIQUE, expires_at timestamptz NOT NULL,
    state text NOT NULL CHECK (state IN ('awaiting_email','pending_review'))
)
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

            $this->getJson(self::PREFIX.'/queue')->assertUnauthorized();
            $this->postWithCsrf(self::PREFIX.'/apply', [...$input, 'district_id'=>(string) Str::ulid()])->assertUnprocessable();
            $this->postWithCsrf(self::PREFIX.'/apply', $input)->assertStatus(202);
            $this->postWithCsrf(self::PREFIX.'/apply', $input)->assertStatus(202);
            $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
            $this->assertCount(1, $transport->messages());
            $proof = $transport->messages()->last()->getOriginalMessage()->getTextBody();

            $this->postWithCsrf('/api/v1/platform/auth/login', ['email'=>$operator->email,'password'=>self::PASSWORD])->assertOk();
            $this->getJson(self::PREFIX.'/queue')->assertForbidden();
            $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code'=>$backup])->assertNoContent();
            $this->get(self::PREFIX.'/queue')->assertOk()->assertDontSee($input['name']);
            $this->postWithCsrf('/api/v1/auth/logout', [])->assertNoContent();

            $this->postWithCsrf(self::PREFIX.'/confirm', ['proof'=>$proof])->assertNoContent();
            $this->postWithCsrf(self::PREFIX.'/confirm', ['proof'=>$proof])->assertUnprocessable();

            $this->postWithCsrf('/api/v1/platform/auth/login', ['email'=>$operator->email,'password'=>self::PASSWORD])->assertOk();
            $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code'=>$secondCode])->assertNoContent();
            $page = $this->get(self::PREFIX.'/queue')->assertOk()->assertSee($input['name'])->assertSee('بانتظار المراجعة')
                ->assertSee('السعدية')->assertDontSee(self::EMAIL)->assertDontSee($input['contact_name']);
            $this->assertSame(1, substr_count((string) $page->getContent(), $input['name']));
            $this->assertSame($before, $counts());
        } finally {
            $trusted->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'legacy')
                ->update(['mode'=>'legacy', 'epoch'=>DB::raw('epoch + 1')]);
        }
    }
}
