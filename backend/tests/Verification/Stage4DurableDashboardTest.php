<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use App\Services\IdentityLock;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/** Explicitly invoked by the disposable persistence harness, not loaded by Laravel. */
final class Stage4DurableDashboardTest extends TestCase
{
    private const EVENT = 'registration.fixture.queue_viewed';
    private const LAB = 'Synthetic Diyala lab';

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** @param array<string,string> $data */
    private function postWithCsrf(string $path, array $data): TestResponse
    {
        return $this->withSession(['_token' => 'synthetic-stage4-csrf'])
            ->postJson($path, $data, ['X-CSRF-TOKEN' => 'synthetic-stage4-csrf']);
    }

    private function seedActor(string $email, string $password, string $secret): User
    {
        $actor = new User;
        $actor->setConnection('owner');
        $actor->email = $email;
        $actor->password = Hash::make($password);
        $actor->status = 'active';
        $actor->email_verified_at = now();
        $actor->mfa_secret = Crypt::encryptString($secret);
        $actor->mfa_confirmed_at = now();
        $actor->save();

        return $actor;
    }

    private function seedLabAdmin(User $admin, User $granter): string
    {
        $owner = DB::connection('owner');
        $organization = (string) Str::ulid();
        $membership = (string) Str::ulid();
        $role = (string) Str::ulid();
        $timestamps = ['created_at' => now(), 'updated_at' => now()];
        $owner->transaction(static function () use ($owner, $admin, $granter, $organization, $membership, $role, $timestamps): void {
            $owner->table('organizations')->insert([
                'id' => $organization, 'type' => 'laboratory', 'display_name' => 'Synthetic existing laboratory',
                'status' => 'active', ...$timestamps,
            ]);
            $owner->table('organization_modules')->insert([
                'organization_id' => $organization, 'module_key' => 'laboratory', 'status' => 'enabled', ...$timestamps,
            ]);
            $owner->table('organization_memberships')->insert([
                'id' => $membership, 'organization_id' => $organization, 'user_id' => $admin->id,
                'status' => 'active', ...$timestamps,
            ]);
            $owner->table('roles')->insert([
                'id' => $role, 'organization_id' => $organization, 'key' => 'organization_admin', ...$timestamps,
            ]);
            $owner->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => 'organization.read']);
            $owner->table('role_assignments')->insert([
                'id' => (string) Str::ulid(), 'organization_id' => $organization, 'membership_id' => $membership,
                'role_id' => $role, 'module_key' => 'laboratory', 'granted_by_user_id' => $granter->id, ...$timestamps,
            ]);
        });

        return $organization;
    }

    private function seedApprovedCatalog(): string
    {
        $owner = DB::connection('owner');
        $otherDistrict = (string) Str::ulid();
        $owner->transaction(static function () use ($owner, $otherDistrict): void {
            $owner->table('countries')->insert([
                'id' => 'IQ', 'name_ar' => 'العراق', 'name_en' => 'Iraq', 'source_ref' => Stage4DiyalaCatalog::BASELINE,
            ]);
            $owner->table('governorates')->insert([
                'id' => Stage4DiyalaCatalog::GOVERNORATE, 'country_id' => 'IQ', 'code' => 'LI-IQ-DIYALA',
                'name_ar' => 'ديالى', 'name_en' => 'Diyala', 'source_ref' => Stage4DiyalaCatalog::BASELINE,
            ]);
            $owner->table('districts')->insert([
                ['id' => Stage4DiyalaCatalog::DISTRICT, 'governorate_id' => Stage4DiyalaCatalog::GOVERNORATE,
                    'code' => 'LI-IQ-DIYALA-JALAWLA', 'name_ar' => 'جلولاء', 'name_en' => 'Jalawla',
                    'source_ref' => Stage4DiyalaCatalog::DISTRICT_SOURCE],
                ['id' => $otherDistrict, 'governorate_id' => Stage4DiyalaCatalog::GOVERNORATE,
                    'code' => 'LI-SYNTHETIC-UNAPPROVED', 'name_ar' => 'قضاء اصطناعي', 'name_en' => 'Synthetic district',
                    'source_ref' => 'Synthetic negative fixture'],
            ]);
            $owner->table('subdistricts')->insert([
                'id' => Stage4DiyalaCatalog::SUBDISTRICT, 'district_id' => Stage4DiyalaCatalog::DISTRICT,
                'code' => 'LI-IQ-DIYALA-SAADIYA', 'name_ar' => 'السعدية', 'name_en' => 'Al-Saadiya',
                'source_ref' => Stage4DiyalaCatalog::SUBDISTRICT_SOURCE,
            ]);
        });

        return $otherDistrict;
    }

    /** @return list<string> */
    private function seedTiedPageRows(): array
    {
        $intake = DB::connection('stage4_intake');
        $rows = [];
        for ($i = 0; $i < 50; $i++) {
            $id = (string) Str::ulid();
            // Each row has only synthetic data and the same allowlisted place.
            $rows[] = [
                'id' => $id, 'lab_name' => 'Synthetic page lab '.($i + 1), 'contact_name' => 'Synthetic page contact',
                'contact_email' => 'page-'.$i.'@example.test', 'governorate_id' => '01KB0000000000000000000006',
                'district_id' => '01KB0000000000000000000201', 'subdistrict_id' => '01KB0000000000000000000202',
                'proof_digest' => hash('sha256', $id.' synthetic'), 'proof_expires_at' => now()->addMinutes(30),
            ];
        }
        $ids = array_column($rows, 'id');
        $intake->transaction(function () use ($intake, $rows, $ids): void {
            $intake->table('stage4_fixture.applications')->insert($rows);
            $changed = $intake->table('stage4_fixture.applications')->whereIn('id', $ids)
                ->update(['verified_at' => DB::raw('statement_timestamp()'), 'proof_digest' => null]);
            $this->assertSame(50, $changed);
        });
        sort($ids, SORT_STRING);

        return $ids;
    }

    public function test_durable_queue_is_private_and_audited_on_the_platform_dashboard(): void
    {
        $config = config('database.connections.pgsql');
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('1', getenv('STAGE4_DISPOSABLE_DASHBOARD'));
        $this->assertSame('127.0.0.1', $config['host']);
        $this->assertSame('li_test', $config['database']);
        $this->assertSame('li_app', $config['username']);
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        config([
            'foundation.web_realm_separation_enabled' => true,
            'database.connections.owner' => array_replace($config, [
                'username' => 'stage4_fixture_bootstrap', 'password' => getenv('STAGE4_DASHBOARD_OWNER'),
            ]),
            'database.connections.stage4_reader' => array_replace($config, [
                'database' => 'li_stage4_persistence_test',
                'username' => 'stage4_fixture_reader', 'password' => getenv('STAGE4_DASHBOARD_READER'),
            ]),
            'database.connections.stage4_intake' => array_replace($config, [
                'database' => 'li_stage4_persistence_test',
                'username' => 'stage4_fixture_intake', 'password' => getenv('STAGE4_DASHBOARD_INTAKE'),
            ]),
        ]);
        $owner = DB::connection('owner');
        $owner->table('web_login_mode_state')->where('id', 1)
            ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
        $this->assertSame('stage4_fixture_reader', DB::connection('stage4_reader')
            ->selectOne('SELECT current_user AS role')->role);

        $secret = (new Google2FA)->generateSecretKey(32);
        $password = 'Synthetic!DiyalaPilot01';
        $operator = $this->seedActor('durable-reviewer@example.test', $password, $secret);
        $owner->table('platform_role_assignments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $operator->id, 'role_key' => 'super_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        View::addNamespace('stage4-fixture', __DIR__.'/../Support/stage4');
        // Registered exclusively here, after the real HTTP route's existing checks.
        View::composer('platform-dashboard', static function ($view): void {
            $actor = request()->user();
            abort_unless($actor instanceof User && request()->session()->get('mfa_verified') === true, 403);
            try {
                [$rows, $next, $place] = DB::transaction(static function () use ($actor) {
                    IdentityLock::check($actor);
                    abort_unless(WebLoginRealm::allows($actor, WebLoginRealm::PLATFORM), 403);
                    $place = Stage4DiyalaCatalog::approvedPlace();
                    abort_unless($place !== null, 503, 'Review queue unavailable.');
                    [$rows, $next] = Stage4ReviewPage::read(request(), $actor->id);
                    Audit::record(self::EVENT, $actor->id);

                    return [$rows, $next, $place];
                });
            } catch (QueryException) {
                // Refuse to render a queue if its read or the audit write failed.
                abort(503, 'Review queue unavailable.');
            }
            $rows->each(static function ($row) use ($place): void {
                $row->governorate = $place->governorate;
                $row->district = $place->district;
                $row->subdistrict = $place->subdistrict;
            });
            $view->with([
                'stage4PilotApplications' => $rows, 'stage4PilotReadOnly' => true, 'stage4PilotNextPage' => $next,
            ]);
        });

        $audit = fn () => $owner->table('audit_events')->where('event', self::EVENT);
        $this->getJson('/platform/dashboard')->assertUnauthorized();
        $this->postWithCsrf('/api/v1/platform/auth/login', ['email' => $operator->email, 'password' => $password])
            ->assertOk();
        $this->getJson('/platform/dashboard')->assertForbidden();
        $this->assertSame(0, $audit()->count());
        $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertNoContent();
        // A valid super-admin cannot see a queue without the approved catalog.
        $this->get('/platform/dashboard')->assertServiceUnavailable()->assertDontSee(self::LAB);
        $this->assertSame(0, $audit()->count());
        $otherDistrict = $this->seedApprovedCatalog();
        $this->get('/platform/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee(self::LAB);
        $this->assertSame(1, $audit()->count());

        // The PostgreSQL harness preloaded one pending request; there is no mail or
        // registration endpoint in this rehearsal. Consume its synthetic proof.
        $digest = hash('sha256', 'stage4-rehearsal-proof-fixture');
        $confirm = fn () => DB::connection('stage4_intake')->affectingStatement(
            'WITH moment AS (SELECT clock_timestamp() AS checked_at)
             UPDATE stage4_fixture.applications a SET verified_at = moment.checked_at, proof_digest = NULL
             FROM moment
             WHERE a.proof_digest = ? AND a.verified_at IS NULL AND a.proof_expires_at > moment.checked_at',
            [$digest],
        );
        $this->assertSame(1, $confirm());
        $this->assertSame(0, $confirm());

        // A confirmed request exists. Wrong parent or provenance must not
        // disclose its row or record a successful read.
        $catalogRow = fn () => $owner->table('subdistricts')->where('id', Stage4DiyalaCatalog::SUBDISTRICT);
        $catalogRow()->update(['district_id' => $otherDistrict]);
        $this->get('/platform/dashboard')->assertServiceUnavailable()->assertDontSee(self::LAB);
        $this->assertSame(1, $audit()->count());
        $catalogRow()->update(['district_id' => Stage4DiyalaCatalog::DISTRICT, 'source_ref' => 'Synthetic unapproved source']);
        $this->get('/platform/dashboard')->assertServiceUnavailable()->assertDontSee(self::LAB);
        $this->assertSame(1, $audit()->count());
        $catalogRow()->update(['source_ref' => Stage4DiyalaCatalog::SUBDISTRICT_SOURCE]);

        $page = $this->get('/platform/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee(self::LAB)->assertSee('01KB0000000000000000000A01')->assertSee('السعدية')->assertSee('بانتظار المراجعة')
            ->assertDontSee('Synthetic contact')->assertDontSee('lab@example.test')
            ->assertDontSee($digest)->assertDontSee('/_verification/diyala-lab-pilot/review/');
        $this->assertSame(1, substr_count((string) $page->getContent(), self::LAB));
        $this->assertSame(2, $audit()->where('actor_id', $operator->id)->whereNull('target_id')->count());

        // A tied timestamp crosses the page boundary; every stable reference
        // must be present once, with another permission and audit check.
        $extra = $this->seedTiedPageRows();
        $first = $this->get('/platform/dashboard')->assertOk();
        $firstHtml = (string) $first->getContent();
        $this->assertSame(50, preg_match_all('/data-stage4-ref="([0-9A-Z]+)"/', $firstHtml, $firstRefs));
        $this->assertSame(['01KB0000000000000000000A01', ...array_slice($extra, 0, 49)], $firstRefs[1]);
        $this->assertSame(1, preg_match('/href="(\/platform\/dashboard\?queue_after=[^"]+)"/', $firstHtml, $link));
        $nextUrl = explode('#', html_entity_decode($link[1], ENT_QUOTES, 'UTF-8'), 2)[0];
        // A browser returns the session cookie issued with the first page.
        $cookieName = config('session.cookie');
        $cookie = $first->getCookie($cookieName, false);
        $this->assertNotNull($cookie);
        $this->withUnencryptedCookie($cookieName, $cookie->getValue());
        $nextPage = $this->get($nextUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('Synthetic page contact');
        $nextHtml = (string) $nextPage->getContent();
        $this->assertDoesNotMatchRegularExpression('/page-[0-9]+@example[.]test/', $nextHtml);
        $this->assertSame(1, preg_match_all('/data-stage4-ref="([0-9A-Z]+)"/', $nextHtml, $nextRefs));
        $this->assertSame([$extra[49]], $nextRefs[1]);
        $nextPage->assertDontSee('queue_after=');
        $this->getJson('/platform/dashboard?queue_after=invalid-fixture')->assertUnprocessable();
        $this->assertSame(4, $audit()->where('actor_id', $operator->id)->whereNull('target_id')->count());
        $this->travel(6)->minutes();
        $this->getJson($nextUrl)->assertUnprocessable();
        $this->travelBack();
        $this->assertSame(4, $audit()->count());

        // Don't change audit permissions. Block only this synthetic event via a
        // validation constraint in the newly created disposable application DB.
        $operatorId = $owner->getPdo()->quote($operator->id);
        $owner->unprepared("ALTER TABLE audit_events ADD CONSTRAINT stage4_fixture_deny_read_audit
            CHECK (event <> 'registration.fixture.queue_viewed' OR actor_id <> {$operatorId}) NOT VALID");
        $this->get('/platform/dashboard')->assertServiceUnavailable()->assertDontSee(self::LAB);
        $this->assertSame(4, $audit()->count());
        $this->postWithCsrf('/api/v1/auth/logout', [])->assertNoContent();
        unset($this->unencryptedCookies[$cookieName]);
        $this->getJson('/platform/dashboard')->assertUnauthorized();
        $this->assertSame(4, $audit()->count());

        // Both users genuinely authenticate through the organization realm
        // with their own TOTP. These are not guest or pre-MFA denials.
        foreach (['lab-admin', 'ordinary-user'] as $kind) {
            $actorSecret = (new Google2FA)->generateSecretKey(32);
            $actor = $this->seedActor($kind.'@example.test', $password, $actorSecret);
            $org = $kind === 'lab-admin' ? $this->seedLabAdmin($actor, $operator) : null;
            $this->postWithCsrf('/api/v1/auth/login', ['email' => $actor->email, 'password' => $password])
                ->assertOk();
            $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($actorSecret)])
                ->assertNoContent();
            $this->getJson('/api/v1/auth/me')->assertOk()->assertJson(['id' => $actor->id, 'mfa_verified' => true]);
            if ($org !== null) {
                $this->getJson('/api/v1/organizations/'.$org)->assertOk()->assertJson(['id' => $org]);
            }
            $this->getJson($nextUrl)->assertForbidden();
            $this->getJson('/platform/dashboard')->assertForbidden()
                ->assertDontSee(self::LAB)->assertDontSee('01KB0000000000000000000A01');
            $this->assertSame(0, $audit()->where('actor_id', $actor->id)->count());
            $this->assertSame(4, $audit()->count());
            $this->postWithCsrf('/api/v1/auth/logout', [])->assertNoContent();
        }

        $secondSecret = (new Google2FA)->generateSecretKey(32);
        $secondOperator = $this->seedActor('another-reviewer@example.test', $password, $secondSecret);
        $owner->table('platform_role_assignments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $secondOperator->id, 'role_key' => 'super_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postWithCsrf('/api/v1/platform/auth/login', ['email' => $secondOperator->email, 'password' => $password])
            ->assertOk();
        $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($secondSecret)])
            ->assertNoContent();
        $this->getJson($nextUrl)->assertUnprocessable();
        $this->assertSame(0, $audit()->where('actor_id', $secondOperator->id)->count());
        $this->get('/platform/dashboard')->assertOk()->assertSee('الصفحة التالية');
        $this->assertSame(1, $audit()->where('actor_id', $secondOperator->id)->whereNull('target_id')->count());
    }
}
