<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Domain\Registration\Stage4DiyalaCatalog;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/** Explicitly invoked by the disposable persistence harness, not loaded by Laravel. */
final class Stage4DurableDashboardTest extends TestCase
{
    private const EVENT = 'registration.local.queue_viewed';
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
        $this->assertSame('li_stage4_local_iam', $config['database']);
        $this->assertSame('li_app', $config['username']);
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        config([
            'foundation.web_realm_separation_enabled' => true,
            'database.connections.owner' => array_replace($config, [
                'username' => 'stage4_fixture_bootstrap', 'password' => getenv('STAGE4_DASHBOARD_OWNER'),
            ]),
            'local_review_queue.reader_password' => getenv('STAGE4_DASHBOARD_READER'),
            'local_review_queue.decider_password' => getenv('STAGE5_DECIDER_PASSWORD'),
            'database.connections.stage5_fixture_owner' => array_replace($config, [
                'database' => 'li_stage4_persistence_test', 'username' => 'stage4_fixture_owner',
                'password' => getenv('STAGE5_FIXTURE_OWNER_PASSWORD'),
            ]),
            'database.connections.stage4_intake' => array_replace($config, [
                'database' => 'li_stage4_persistence_test',
                'username' => 'stage4_fixture_intake', 'password' => getenv('STAGE4_DASHBOARD_INTAKE'),
            ]),
        ]);
        $owner = DB::connection('owner');
        $owner->table('web_login_mode_state')->where('id', 1)
            ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);

        $secret = (new Google2FA)->generateSecretKey(32);
        $password = 'Synthetic!DiyalaPilot01';
        $operator = $this->seedActor('durable-reviewer@example.test', $password, $secret);
        $owner->table('platform_role_assignments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $operator->id, 'role_key' => 'super_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertFalse(config('local_review_queue.enabled'));
        app()->instance('env', 'local');

        $audit = fn () => $owner->table('audit_events')->where('event', self::EVENT);
        $this->getJson('/platform/dashboard')->assertUnauthorized();
        $this->postWithCsrf('/api/v1/platform/auth/login', ['email' => $operator->email, 'password' => $password])
            ->assertOk();
        $this->getJson('/platform/dashboard')->assertForbidden();
        config(['local_review_queue.enabled' => true]);
        $this->assertSame(0, $audit()->count());
        $this->postWithCsrf('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertNoContent();
        config(['local_review_queue.enabled' => false]);
        $this->get('/platform/dashboard')->assertOk()->assertDontSee('data-stage4-local');
        $this->postWithCsrf('/platform/dashboard/registration-page', ['queue_after' => 'fixture'])->assertNotFound();
        config(['local_review_queue.enabled' => true]);
        app()->instance('env', 'staging');
        $this->get('/platform/dashboard')->assertOk()->assertDontSee('data-stage4-local');
        $this->postWithCsrf('/platform/dashboard/registration-page', ['queue_after' => 'fixture'])->assertNotFound();
        app()->instance('env', 'local');
        $this->withHeaders(['X-Forwarded-For' => '192.0.2.20'])->get('/platform/dashboard')
            ->assertOk()->assertDontSee('data-stage4-local');
        $this->flushHeaders();
        $this->assertSame(0, $audit()->count());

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
            ->assertDontSee($digest)->assertDontSee('مراجعة الطلب');
        $this->assertSame(1, substr_count((string) $page->getContent(), self::LAB));
        $this->assertSame(2, $audit()->where('actor_id', $operator->id)->whereNull('target_id')->count());

        $planPath = '/platform/dashboard/local-review/01KB0000000000000000000A01';
        $plan = ['tier' => 'gold', 'term' => 'yearly', 'licence' => 'yes', 'authority' => 'yes'];
        $fixtureOwner = DB::connection('stage5_fixture_owner');
        $decisionAudit = fn () => $fixtureOwner->table('stage4_fixture.plan_decision_audit');
        $decisions = fn () => $fixtureOwner->table('stage4_fixture.plan_decisions');
        $this->assertFalse(config('local_review_queue.decisions_enabled'));
        $this->get($planPath)->assertNotFound();
        $this->postWithCsrf($planPath, $plan)->assertNotFound();
        config(['local_review_queue.decisions_enabled' => true]);
        $this->get($planPath)->assertOk()->assertSee('اختيار الباقة والمدة')->assertSee(self::LAB)
            ->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('lab@example.test');
        $this->postJson($planPath, $plan)->assertStatus(419);
        $this->withSession(['step_up_at' => time() - 301]);
        $this->postWithCsrf($planPath, $plan)->assertForbidden();
        $this->withSession(['step_up_at' => time()]);
        $this->postWithCsrf($planPath, [...$plan, 'authority' => 'no'])->assertUnprocessable();
        $this->postWithCsrf($planPath, [...$plan, 'activated_at' => '2027-01-01'])->assertUnprocessable();
        $this->assertSame(0, $decisions()->count());

        $fixtureOwner->statement("ALTER TABLE stage4_fixture.plan_decision_audit ADD CONSTRAINT synthetic_audit_fault CHECK (event <> 'registration.synthetic.approved') NOT VALID");
        $this->postWithCsrf($planPath, $plan)->assertServiceUnavailable();
        $this->assertSame(0, $decisions()->count());
        $fixtureOwner->statement("ALTER TABLE stage4_fixture.plan_decision_audit DROP CONSTRAINT synthetic_audit_fault");

        $this->postWithCsrf($planPath, $plan)->assertStatus(303)->assertRedirect($planPath);
        $this->postWithCsrf($planPath, $plan)->assertStatus(303);
        $this->postWithCsrf($planPath, [...$plan, 'term' => 'monthly'])->assertConflict();
        $this->assertSame(1, $decisionAudit()->where('actor_id', $operator->id)->count());
        $this->assertSame(1, $decisionAudit()->count());
        $this->assertSame('approved_pending_setup', $decisions()->sole()->state);
        $this->get($planPath)->assertOk()->assertSee('مقبول بانتظار التفعيل')->assertSee('الذهبية')
            ->assertSee('سنوي')->assertSee('ما بدأ')->assertDontSee('lab@example.test');

        // A tied timestamp crosses the page boundary; every stable reference
        // must be present once, with another permission and audit check.
        $extra = $this->seedTiedPageRows();
        $first = $this->get('/platform/dashboard')->assertOk()->assertSee('مقبول بانتظار التفعيل')->assertSee('عرض القرار');
        $firstHtml = (string) $first->getContent();
        $this->assertSame(50, preg_match_all('/data-stage4-ref="([0-9A-Z]+)"/', $firstHtml, $firstRefs));
        $this->assertSame(['01KB0000000000000000000A01', ...array_slice($extra, 0, 49)], $firstRefs[1]);
        $this->assertSame(1, preg_match('/name="queue_after" value="([^"]+)"/', $firstHtml, $token));
        $pageData = ['queue_after' => html_entity_decode($token[1], ENT_QUOTES, 'UTF-8')];
        $pagePath = '/platform/dashboard/registration-page';
        $first->assertDontSee('queue_after=');
        $cookieName = config('session.cookie');
        $cookie = $first->getCookie($cookieName, false);
        $this->assertNotNull($cookie);
        $this->withCredentials()->withUnencryptedCookie($cookieName, $cookie->getValue());
        $this->postJson($pagePath, $pageData)->assertStatus(419);
        $nextPage = $this->postWithCsrf($pagePath, $pageData)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('Synthetic page contact');
        $nextHtml = (string) $nextPage->getContent();
        $this->assertDoesNotMatchRegularExpression('/page-[0-9]+@example[.]test/', $nextHtml);
        $this->assertSame(1, preg_match_all('/data-stage4-ref="([0-9A-Z]+)"/', $nextHtml, $nextRefs));
        $this->assertSame([$extra[49]], $nextRefs[1]);
        $nextPage->assertDontSee('الصفحة التالية');
        $this->postWithCsrf($pagePath, ['queue_after' => 'invalid-fixture'])->assertUnprocessable();
        $this->postWithCsrf($pagePath.'?queue_after=fixture', $pageData)->assertUnprocessable();
        $this->assertSame(4, $audit()->where('actor_id', $operator->id)->whereNull('target_id')->count());
        $this->travel(6)->minutes();
        $this->postWithCsrf($pagePath, $pageData)->assertUnprocessable();
        $this->travelBack();
        $this->assertSame(4, $audit()->count());

        // Don't change audit permissions. Block only this synthetic event via a
        // validation constraint in the newly created disposable application DB.
        $operatorId = $owner->getPdo()->quote($operator->id);
        $owner->unprepared("ALTER TABLE audit_events ADD CONSTRAINT stage4_fixture_deny_read_audit
            CHECK (event <> 'registration.local.queue_viewed' OR actor_id <> {$operatorId}) NOT VALID");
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
            $this->postWithCsrf($pagePath, $pageData)->assertForbidden();
            $this->postWithCsrf($planPath, $plan)->assertForbidden();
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
        $this->postWithCsrf($pagePath, $pageData)->assertUnprocessable();
        $this->assertSame(0, $audit()->where('actor_id', $secondOperator->id)->count());
        $secondPage = $this->get('/platform/dashboard')->assertOk()->assertSee('الصفحة التالية');
        $this->assertSame(1, $audit()->where('actor_id', $secondOperator->id)->whereNull('target_id')->count());
        $this->assertSame(1, preg_match('/name="queue_after" value="([^"]+)"/', (string) $secondPage->getContent(), $secondToken));
        $secondCookie = $secondPage->getCookie($cookieName, false);
        $this->assertNotNull($secondCookie);
        $this->withUnencryptedCookie($cookieName, $secondCookie->getValue());
        // Withdraw the synthetic operator role after the next-page form has been issued.
        $owner->table('platform_role_assignments')->where('user_id', $secondOperator->id)->update(['revoked_at' => now()]);
        $this->postWithCsrf($pagePath, ['queue_after' => html_entity_decode($secondToken[1], ENT_QUOTES, 'UTF-8')])
            ->assertUnauthorized()->assertDontSee(self::LAB);
        $this->assertSame(1, $audit()->where('actor_id', $secondOperator->id)->count());
    }
}
