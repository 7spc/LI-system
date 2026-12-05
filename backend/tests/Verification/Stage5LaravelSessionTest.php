<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Models\User;
use App\Services\Provisioning;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\Stage5ExistingManagerRoute;

final class Stage5LaravelSessionTest extends TestCase
{
    private const PASSWORD = 'Synthetic!Password123';
    private Connection $owner;
    private Connection $reviewWriter;
    private User $manager;
    private User $platform;
    private string $seed;
    private string $recovery;
    private string $firstLab;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('li_test', DB::connection()->getDatabaseName());
        self::assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        $owner = config('database.connections.pgsql');
        $owner['username'] = getenv('TEST_OWNER_USERNAME');
        $owner['password'] = getenv('TEST_OWNER_PASSWORD');
        self::assertSame('fixture_admin', $owner['username']);
        config(['database.connections.stage5_owner' => $owner, 'stage5.local_session_fixture' => true,
            'foundation.web_realm_separation_enabled' => true]);
        $this->owner = DB::connection('stage5_owner');
        $writer = $owner;
        $writer['username'] = 'stage5_review_writer';
        $writer['password'] = getenv('STAGE5_REVIEWER_PASSWORD');
        self::assertIsString($writer['password']);
        config(['database.connections.stage5_review_writer' => $writer]);
        $this->reviewWriter = DB::connection('stage5_review_writer');
        $this->owner->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
            ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
        Cache::flush();

        $this->platform = $platform = $this->createUser(true);
        $this->withCredentials();
        $this->manager = $this->createUser();
        $this->seed = Crypt::decryptString($this->manager->mfa_secret);
        $this->recovery = bin2hex(random_bytes(16));
        $this->owner->table('users')->where('id', $this->manager->id)
            ->update(['recovery_codes' => json_encode([hash('sha256', $this->recovery)], JSON_THROW_ON_ERROR)]);
        // Existing ordinary access is seeded via the normal tenant service. No worker runs.
        $provision = app(Provisioning::class);
        $this->firstLab = $provision->create($platform, (string) Str::uuid(), 'Synthetic first lab', $this->manager->email);
        $outbox = $this->owner->table('notification_outbox')->where('organization_id', $this->firstLab)->first();
        $payload = json_decode(Crypt::decryptString($outbox->encrypted_payload), true, flags: JSON_THROW_ON_ERROR);
        $provision->accept($this->manager->fresh(), $this->firstLab, $payload['token']);
        $this->seedCase('second-lab', $this->manager);
        $this->seedCase('same-code-other-lab', $this->manager);
        $this->seedCase('different-person', $this->createUser());
        $this->seedCase('platform-only', $platform);
        $this->seedCase('missing-review-audit', $this->manager);
        $this->seedCase('stale-review', $this->manager);
        foreach (['same-code-other-lab', 'different-person', 'stale-review'] as $case) {
            self::assertSame('saved', $this->publishDecision($case));
        }
        // Test-owner conditioning of an incomplete historical state, not exposed to the runtime role.
        $this->owner->table('setup_fixture.reviewed_plan')->insert([
            'application_id' => 'missing-review-audit', 'approval_revision' => 1, 'plan_revision' => 5,
            'manager_id' => $this->manager->id, 'first_lab' => $this->firstLab,
            'reviewer_id' => $this->platform->id, 'approved_at' => now(),
        ]);
        $this->owner->table('setup_fixture.approval')->where('id', 'stale-review')->update(['revision' => 2]);
    }

    private function createUser(bool $platform = false): User
    {
        $user = new User;
        $user->setConnection('stage5_owner');
        $user->email = Str::lower(Str::random(15)).'@example.test';
        $user->password = Hash::make(self::PASSWORD);
        $user->status = 'active';
        $user->email_verified_at = now();
        $user->mfa_confirmed_at = now();
        $user->mfa_secret = Crypt::encryptString((new Google2FA)->generateSecretKey(32));
        $user->recovery_codes = [];
        $user->save();
        if ($platform) {
            $code = hash('sha256', str_repeat('b', 32));
            $this->owner->table('users')->where('id', $user->id)->update(['recovery_codes' => json_encode([$code], JSON_THROW_ON_ERROR)]);
            $this->owner->table('platform_role_assignments')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $user->id, 'role_key' => 'super_admin',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::findOrFail($user->id);
    }

    private function seedCase(string $case, User $actor): void
    {
        $this->owner->table('setup_fixture.approval')->insert([
            'id' => $case, 'revision' => 1, 'recipient_ref' => $actor->id, 'plan_revision' => 5,
            'approved' => true, 'email_verified' => true, 'held' => false, 'identity_kind' => 'existing',
        ]);
        $this->owner->table('setup_fixture.laravel_lab_case')->insert(['application_id' => $case, 'first_lab' => $this->firstLab]);
    }

    private function publishDecision(string $case, int $planRevision = 5, ?string $reviewer = null): string
    {
        return (string) $this->reviewWriter->selectOne(
            'SELECT setup_fixture.record_reviewed_plan(?, CAST(? AS integer), ?) AS status',
            [$case, $planRevision, $reviewer ?? $this->platform->id],
        )->status;
    }

    private function retainCookie(TestResponse $response): TestResponse
    {
        $name = (string) config('session.cookie');
        $cookie = $response->getCookie($name, decrypt: false);
        if ($cookie !== null) {
            $this->withUnencryptedCookie($name, $cookie->getValue());
        }

        return $response;
    }

    private function csrfPost(string $path, array $data): TestResponse
    {
        Auth::forgetGuards();
        $token = $this->retainCookie($this->getJson('/api/v1/auth/csrf'))->assertOk()->json('csrf_token');
        Auth::forgetGuards();

        return $this->retainCookie($this->postJson($path, $data, ['X-CSRF-TOKEN' => $token]));
    }

    private function activate(string $case, string $code, array $extra = []): TestResponse
    {
        return $this->csrfPost(Stage5ExistingManagerRoute::PATH, ['application' => $case, 'code' => $code] + $extra);
    }

    private function snapshot(): array
    {
        return [
            $this->owner->table('organizations')->where('id', $this->firstLab)->first(),
            $this->owner->table('organization_memberships')->where('organization_id', $this->firstLab)->get()->all(),
            $this->owner->table('role_assignments')->where('organization_id', $this->firstLab)->get()->all(),
            $this->owner->table('users')->where('id', $this->manager->id)->first(['id', 'password', 'mfa_secret', 'status', 'security_version']),
        ];
    }

    private function starts(): int
    {
        return $this->owner->table('setup_fixture.subscription_start')->count();
    }

    public function test_real_session_csrf_totp_and_atomic_second_lab_receipt(): void
    {
        $this->activate('second-lab', '123456')->assertNotFound();
        Stage5ExistingManagerRoute::register();
        $this->activate('second-lab', '123456')->assertUnauthorized();

        $this->csrfPost('/api/v1/auth/login', ['email' => $this->manager->email, 'password' => self::PASSWORD])->assertOk();
        $this->activate('second-lab', '123456')->assertForbidden(); // No MFA yet.
        $this->csrfPost('/api/v1/auth/mfa/challenge', ['code' => $this->recovery])->assertNoContent();
        $this->travel(61)->seconds();
        $before = $this->snapshot();
        $totp = new Google2FA;
        $code = $totp->getCurrentOtp($this->seed);
        // Separation: ordinary runtime can't publish; the publisher can't read or activate.
        $runtime = DB::selectOne("SELECT has_function_privilege('setup_fixture.record_reviewed_plan(text,integer,text)', 'EXECUTE') AS allowed");
        self::assertFalse($runtime->allowed);
        $review = $this->reviewWriter->selectOne(<<<'SQL'
            SELECT has_function_privilege('setup_fixture.laravel_finish(text,text,text,integer,text,boolean)', 'EXECUTE') AS can_activate,
                   has_table_privilege('setup_fixture.reviewed_plan', 'SELECT') AS can_read
        SQL);
        self::assertFalse($review->can_activate);
        self::assertFalse($review->can_read);

        $oldStep = User::findOrFail($this->manager->id)->mfa_last_step;
        $this->activate('second-lab', $code)->assertForbidden();
        $this->activate('missing-review-audit', $code)->assertForbidden();
        $this->activate('stale-review', $code)->assertForbidden();
        self::assertSame($oldStep, User::findOrFail($this->manager->id)->mfa_last_step);
        self::assertSame(0, $this->starts());
        self::assertSame('denied', $this->publishDecision('second-lab', 6));
        self::assertSame('denied', $this->publishDecision('second-lab', 5, $this->manager->id));
        $this->owner->unprepared(<<<'SQL'
            CREATE FUNCTION setup_fixture.fail_review_audit() RETURNS trigger LANGUAGE plpgsql
            AS $$ BEGIN RAISE EXCEPTION 'synthetic review audit failure'; END; $$;
            CREATE TRIGGER review_fault BEFORE INSERT ON setup_fixture.reviewed_plan_audit
            FOR EACH ROW EXECUTE FUNCTION setup_fixture.fail_review_audit();
        SQL);
        try {
            $this->publishDecision('second-lab');
            self::fail('An audited decision must fail as a unit');
        } catch (\Illuminate\Database\QueryException $expected) {
            self::assertSame('P0001', $expected->getCode());
        }
        self::assertFalse($this->owner->table('setup_fixture.reviewed_plan')->where('application_id', 'second-lab')->exists());
        self::assertFalse($this->owner->table('setup_fixture.reviewed_plan_audit')->where('application_id', 'second-lab')->exists());
        $this->owner->unprepared('DROP TRIGGER review_fault ON setup_fixture.reviewed_plan_audit');
        self::assertSame('saved', $this->publishDecision('second-lab'));
        self::assertSame('unchanged', $this->publishDecision('second-lab'));
        self::assertSame('conflict', $this->publishDecision('second-lab', 6));
        self::assertSame(0, $this->starts());
        $this->travel(61)->seconds();
        $this->postJson(Stage5ExistingManagerRoute::PATH, ['application' => 'second-lab', 'code' => $code])->assertStatus(419);
        $this->activate('different-person', $code)->assertForbidden();
        $this->activate('second-lab', $code, ['verified_here' => true])->assertUnprocessable();
        $this->activate('second-lab', $code, ['plan_revision' => 6])->assertUnprocessable();
        $this->activate('second-lab', $this->recovery)->assertUnprocessable();
        $invalid = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        while ($totp->verifyKey($this->seed, $invalid, 1)) {
            $invalid = str_pad((string) (((int) $invalid + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        }
        $this->activate('second-lab', $invalid)->assertForbidden();
        $this->travel(61)->seconds(); // Normal account throttle remains active.
        self::assertSame(0, $this->starts());

        $this->owner->unprepared(<<<'SQL'
            CREATE FUNCTION setup_fixture.laravel_audit_fault() RETURNS trigger LANGUAGE plpgsql
            AS $$ BEGIN RAISE EXCEPTION 'synthetic audit failure'; END; $$;
            CREATE TRIGGER reject_stage5_audit BEFORE INSERT ON setup_fixture.activation_audit
            FOR EACH ROW EXECUTE FUNCTION setup_fixture.laravel_audit_fault();
        SQL);
        $oldStep = User::findOrFail($this->manager->id)->mfa_last_step;
        $this->activate('second-lab', $code)->assertServerError();
        self::assertSame(0, $this->starts());
        self::assertSame(0, $this->owner->table('setup_fixture.lab_manager')->count());
        self::assertSame(0, $this->owner->table('setup_fixture.laravel_receipt')->count());
        self::assertSame($oldStep, User::findOrFail($this->manager->id)->mfa_last_step);
        $this->owner->unprepared('DROP TRIGGER reject_stage5_audit ON setup_fixture.activation_audit');

        $receipt = $this->activate('second-lab', $code)->assertOk()
            ->assertJsonPath('activation.chosen_plan_revision', 5)->assertJsonPath('activation.tier', 'gold')
            ->assertJsonPath('activation.period', 'yearly')->json('activation');
        $this->activate('second-lab', $code)->assertOk()->assertJsonPath('activation', $receipt);
        $this->activate('same-code-other-lab', $code)->assertForbidden();
        self::assertSame(1, $this->starts());
        self::assertSame(1, $this->owner->table('setup_fixture.activation_audit')->count());
        self::assertEquals($before, $this->snapshot());
        $this->getJson('/api/v1/organizations/'.$this->firstLab)->assertOk()->assertJsonPath('id', $this->firstLab);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('id', $this->manager->id);
        $this->owner->table('setup_fixture.approval')->where('id', 'second-lab')->update(['held' => true, 'revision' => 2]);
        $this->activate('second-lab', $code)->assertForbidden();
        $this->csrfPost('/api/v1/auth/logout', [])->assertNoContent();
        $this->activate('second-lab', $code)->assertUnauthorized();
        $this->csrfPost('/api/v1/platform/auth/login', ['email' => $this->platform->email, 'password' => self::PASSWORD])->assertOk();
        $this->csrfPost('/api/v1/auth/mfa/challenge', ['code' => str_repeat('b', 32)])->assertNoContent();
        $this->activate('platform-only', $code)->assertForbidden();
        self::assertSame(1, $this->starts());
    }
}
