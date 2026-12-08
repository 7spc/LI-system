<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

final class LaboratoryReviewQueueTest extends TestCase
{
    private const PATH = '/platform/laboratory-applications';

    private const READER = 'lab_registration.read_review_queue(text, bigint, bigint, text, text)';

    private const PASSWORD = 'Fixture only!Testing123';

    private Connection $owner;

    private array $location;

    public function test_queue_is_default_off_privacy_minimized_and_audited_on_every_authorized_page(): void
    {
        self::assertSame('testing', $this->app->environment());
        self::assertSame('li_test', DB::connection()->getDatabaseName());
        self::assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        $config = config('database.connections.pgsql');
        self::assertSame('127.0.0.1', $config['host']);
        $config['username'] = getenv('TEST_OWNER_USERNAME');
        $config['password'] = getenv('TEST_OWNER_PASSWORD');
        self::assertSame('fixture_admin', $config['username']);
        config(['database.connections.queue_owner' => $config]);
        $this->owner = DB::connection('queue_owner');
        $this->owner->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
            ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
        config(['foundation.web_realm_separation_enabled' => true]);

        try {
            $this->exerciseQueue();
        } finally {
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::READER.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON SCHEMA lab_registration FROM li_app');
            $this->owner->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'legacy')
                ->update(['mode' => 'legacy', 'epoch' => DB::raw('epoch + 1')]);
        }
    }

    private function exerciseQueue(): void
    {
        $this->get(self::PATH)->assertUnauthorized();
        [$operator, $totp] = $this->operator(true);
        $this->postIdentity('platform/auth/login', $operator)->assertOk();
        $this->get(self::PATH)->assertForbidden();
        $this->mfa($totp);
        $this->get('/platform/dashboard')->assertDontSee(self::PATH);
        $this->get(self::PATH)->assertNotFound();

        config(['laboratory_review_queue.enabled' => true]);
        // Enabling Laravel alone grants neither database access nor a partial view.
        $this->get(self::PATH)->assertStatus(503);
        self::assertSame(0, $this->reads($operator));
        $this->owner->statement('GRANT USAGE ON SCHEMA lab_registration TO li_app');
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::READER.' TO li_app');
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.review_evidence', 'SELECT') AS evidence,
            has_table_privilege(current_user, 'lab_registration.approval_cases', 'SELECT') AS cases,
            has_table_privilege(current_user, 'lab_registration.approval_decisions', 'INSERT') AS decision");
        self::assertFalse($acl->evidence);
        self::assertFalse($acl->cases);
        self::assertFalse($acl->decision);

        $this->setLocation();
        $pending = [];
        for ($i = 0; $i < 51; $i++) {
            $pending[] = $this->seedCase($i === 0 ? 'held' : 'submitted', $i === 0 ? str_repeat('0', 26) : null);
        }
        sort($pending, SORT_STRING);
        $withdrawn = $this->seedCase('withdrawn');
        $approved = $this->seedCase('approved');
        $unconfirmed = $this->seedCase('unconfirmed');
        $this->get('/platform/dashboard')->assertSee(self::PATH);
        $page = $this->get(self::PATH)->assertOk()
            ->assertDontSee($withdrawn)->assertDontSee($approved)->assertDontSee($unconfirmed)
            ->assertSee('موقوف للمطابقة')->assertSee('محافظة اختبارية');
        self::assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $rows = $page->viewData('rows');
        self::assertSame(array_slice($pending, 0, 50), array_column($rows, 'application_id'));
        self::assertSame(['application_id', 'governorate', 'district', 'subdistrict', 'duplicate_held'], array_keys((array) $rows[0]));
        self::assertSame(1, $this->reads($operator));

        $cursor = $page->viewData('next');
        self::assertIsString($cursor);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post(self::PATH, ['cursor' => $cursor])->assertStatus(419);
        $this->nextPage('invalid')->assertUnprocessable();
        $second = $this->nextPage($cursor)->assertOk();
        self::assertSame([$pending[50]], array_column($second->viewData('rows'), 'application_id'));
        self::assertNull($second->viewData('next'));
        $this->travel(6)->minutes();
        $this->nextPage($cursor)->assertUnprocessable();
        $this->travelBack();
        self::assertSame(2, $this->reads($operator));
        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_queue_audit
            CHECK (event <> 'registration.review_queue.viewed') NOT VALID");
        try {
            $this->get(self::PATH)->assertStatus(503)->assertDontSee($pending[0]);
            self::assertSame(2, $this->reads($operator));
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_queue_audit');
        }

        [$otherOperator, $otherTotp] = $this->operator(true);
        $this->postIdentity('platform/auth/login', $otherOperator)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->mfa($otherTotp);
        $this->nextPage($cursor)->assertUnprocessable();
        self::assertSame(0, $this->reads($otherOperator));
        $this->owner->table('platform_role_assignments')->where('user_id', $otherOperator->id)->update(['revoked_at' => now()]);
        $this->get(self::PATH)->assertUnauthorized();

        [$ordinary, $ordinaryTotp] = $this->operator(false);
        $this->postIdentity('auth/login', $ordinary)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->mfa($ordinaryTotp);
        $this->get(self::PATH)->assertForbidden();
        self::assertSame(0, $this->reads($ordinary));
    }

    private function reads(User $actor): int
    {
        return $this->owner->table('audit_events')->where('actor_id', $actor->id)
            ->where('event', 'registration.review_queue.viewed')->whereNull('target_id')->count();
    }

    private function nextPage(string $cursor): TestResponse
    {
        return $this->post(self::PATH, ['cursor' => $cursor, '_token' => session()->token()]);
    }

    private function postIdentity(string $path, User $user): TestResponse
    {
        return $this->withSession(['_token' => 'queue-test-csrf'])->postJson('/api/v1/'.$path,
            ['email' => $user->email, 'password' => self::PASSWORD], ['X-CSRF-TOKEN' => 'queue-test-csrf']);
    }

    private function mfa(string $secret): void
    {
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)],
            ['X-CSRF-TOKEN' => session()->token()])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    /** @return array{User, string} */
    private function operator(bool $platform): array
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $u = new User;
        $u->setConnection('queue_owner');
        $u->email = Str::lower(Str::random(16)).'@example.test';
        $u->password = Hash::make(self::PASSWORD);
        $u->status = 'active';
        $u->email_verified_at = now();
        $u->mfa_confirmed_at = now();
        $u->mfa_secret = Crypt::encryptString($secret);
        $u->save();
        if ($platform) {
            $this->owner->table('platform_role_assignments')->insert([
                'id' => $this->id(), 'user_id' => $u->id, 'role_key' => 'super_admin', 'created_at' => now(),
            ]);
        }

        return [$u, $secret];
    }

    private function setLocation(): void
    {
        $this->owner->table('countries')->insertOrIgnore([
            'id' => 'ZZ', 'name_ar' => 'بلد اختبار', 'name_en' => 'Synthetic', 'source_ref' => 'test-only',
        ]);
        $g = $this->id();
        $d = $this->id();
        $s = $this->id();
        $labels = ['name_ar' => 'محافظة اختبارية', 'name_en' => 'Synthetic', 'source_ref' => 'test-only'];
        $this->owner->table('governorates')->insert($labels + ['id' => $g, 'country_id' => 'ZZ', 'code' => $g]);
        $this->owner->table('districts')->insert($labels + ['id' => $d, 'governorate_id' => $g, 'code' => $d]);
        $this->owner->table('subdistricts')->insert($labels + ['id' => $s, 'district_id' => $d, 'code' => $s]);
        $this->location = ['governorate_id' => $g, 'district_id' => $d, 'subdistrict_id' => $s];
    }

    private function seedCase(string $state, ?string $case = null): string
    {
        $case ??= $this->id();
        $this->owner->table('lab_registration.approval_cases')->insert([
            'application_id' => $case, 'target_organization_id' => $this->id(),
        ]);
        if ($state === 'unconfirmed') {
            return $case;
        }
        $evidence = $this->location + ['application_id' => $case, 'revision' => 1,
            'state' => 'submitted', 'email_verification_ref' => $this->id(), 'duplicate_state' => 'unchecked'];
        $rows = $this->owner->table('lab_registration.review_evidence');
        $rows->insert($evidence);
        if ($state === 'withdrawn') {
            $rows->insert(array_replace($evidence, ['revision' => 2, 'state' => 'withdrawn']));
        }
        if (in_array($state, ['held', 'approved'], true)) {
            $reviewer = $this->id();
            $rows->insert(array_replace($evidence, ['revision' => 2, 'reviewer_id' => $reviewer,
                'licence_check_ref' => $this->id(), 'authority_check_ref' => $this->id(),
                'duplicate_state' => $state === 'held' ? 'held' : 'clear', 'duplicate_check_ref' => $this->id()]));
            if ($state === 'approved') {
                $this->owner->table('lab_registration.approval_decisions')->insert([
                    'application_id' => $case, 'revision' => 1, 'evidence_revision' => 2, 'reviewer_id' => $reviewer,
                    'operation_id' => $this->id(), 'event' => 'approved', 'tier' => 'gold', 'term' => 'yearly',
                ]);
            }
        }

        return $case;
    }

    private function id(): string
    {
        return Str::upper((string) Str::ulid());
    }
}
