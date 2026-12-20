<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Mfa;
use App\Services\Provisioning;
use App\Services\TenantAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LiSystem\Domain\Iam\LaravelTenantTransaction;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FoundationTest extends TestCase
{
    private const PASSWORD = 'Synthetic!Password123';

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $owner = config('database.connections.pgsql');
        $owner['username'] = getenv('TEST_OWNER_USERNAME') ?: 'postgres';
        $owner['password'] = getenv('TEST_OWNER_PASSWORD') ?: '';
        config(['database.connections.owner' => $owner]);
        Cache::flush();
        $this->setWebLoginRealm(false);
    }

    protected function tearDown(): void
    {
        try {
            if (config('foundation.web_realm_separation_enabled') === true) {
                $this->setWebLoginRealm(false);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function setWebLoginRealm(bool $enabled): void
    {
        $mode = $enabled ? 'separated' : 'legacy';
        DB::connection('owner')->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', $mode)
            ->update(['mode' => $mode, 'epoch' => DB::raw('epoch + 1')]);
        config(['foundation.web_realm_separation_enabled' => $enabled]);
    }

    private function user(bool $platform = false): User
    {
        $u = new User;
        $u->setConnection('owner');
        $u->email = Str::lower(Str::random(16)).'@example.test';
        $u->password = Hash::make(self::PASSWORD);
        $u->status = 'active';
        $u->security_version = 1;
        $u->email_verified_at = now();
        $u->mfa_secret = Crypt::encryptString((new Google2FA)->generateSecretKey(32));
        $u->mfa_confirmed_at = now();
        $u->save();
        if ($platform) {
            DB::connection('owner')->table('platform_role_assignments')->insert(['id' => (string) Str::ulid(), 'user_id' => $u->id, 'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now()]);
        }

        return User::findOrFail($u->id);
    }

    private function signIn(User $u, bool $mfa = true): void
    {
        $this->actingAs($u)->withSession(['_token' => 'synthetic-csrf-token', 'security_version' => (int) $u->security_version, 'authenticated_at' => time(), 'mfa_verified' => $mfa, 'step_up_at' => time(),
            'web_login_epoch' => \App\Domain\Iam\WebLoginRealm::currentEpoch()]);
    }

    private function sendPost(string $uri, array $data = []): TestResponse
    {
        return $this->withSession(['_token' => 'synthetic-csrf-token'])->postJson('/api/v1/'.$uri, $data, ['X-CSRF-TOKEN' => 'synthetic-csrf-token']);
    }

    private function provision(User $platform, User $admin): array
    {
        $org = app(Provisioning::class)->create($platform, (string) Str::uuid(), 'Synthetic lab', $admin->email);
        $out = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->first();
        $payload = json_decode(Crypt::decryptString($out->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
        $member = app(Provisioning::class)->accept($admin, $org, $payload['token']);

        return [$org, $member];
    }

    public function test_runtime_is_non_owner_and_cannot_grant_platform_roles(): void
    {
        $r = DB::selectOne('SELECT rolsuper,rolbypassrls FROM pg_roles WHERE rolname=current_user');
        $this->assertFalse($r->rolsuper);
        $this->assertFalse($r->rolbypassrls);
        $this->assertNotEquals(DB::selectOne('SELECT current_user AS name')->name, DB::selectOne("SELECT tableowner FROM pg_tables WHERE tablename='users' AND schemaname='public'")->tableowner);
        $this->expectException(QueryException::class);
        DB::table('platform_role_assignments')->insert(['id' => (string) Str::ulid(), 'user_id' => (string) Str::ulid(), 'role_key' => 'super_admin']);
    }

    public function test_csrf_is_enforced_even_in_tests(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'anything'])->assertStatus(419);
    }

    public function test_login_rotates_session_requires_mfa_and_hides_secrets(): void
    {
        $u = $this->user();
        $this->withSession(['_token' => 'synthetic-csrf-token']);
        $old = session()->getId();
        $this->sendPost('auth/login', ['email' => $u->email, 'password' => self::PASSWORD])->assertOk()->assertJson(['mfa_required' => true]);
        $this->assertNotSame($old, session()->getId());
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissingPath('password')->assertJsonMissingPath('mfa_secret');
        $this->sendPost('platform/organizations', ['name' => 'test', 'email' => $u->email, 'request_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_unknown_and_wrong_password_are_generic_and_throttled(): void
    {
        $u = $this->user();
        $a = $this->sendPost('auth/login', ['email' => $u->email, 'password' => 'wrong']);
        $b = $this->sendPost('auth/login', ['email' => 'absent@example.test', 'password' => 'wrong']);
        $a->assertStatus(422);
        $this->assertSame($a->json('message'), $b->json('message'));
        for ($i = 0; $i < 4; $i++) {
            $this->sendPost('auth/login', ['email' => $u->email, 'password' => 'wrong'])->assertStatus(422);
        }
        $this->sendPost('auth/login', ['email' => $u->email, 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_web_realm_separation_is_disabled_by_default(): void
    {
        $this->setWebLoginRealm(false);
        $platform = $this->user(true);
        $this->sendPost('platform/auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertNotFound();
        $this->sendPost('auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJson(['mfa_required' => true]);
        $this->assertNull(session()->get('web_login_realm'));
    }

    public function test_web_realm_login_rejects_wrong_identity_and_client_selected_realm(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $ordinary = $this->user();
        $wrongRealm = $this->sendPost('auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertStatus(422);
        $wrongPassword = $this->sendPost('auth/login', ['email' => $ordinary->email, 'password' => 'wrong'])
            ->assertStatus(422);
        $this->assertSame($wrongPassword->json('message'), $wrongRealm->json('message'));
        $this->sendPost('platform/auth/login', ['email' => $ordinary->email, 'password' => self::PASSWORD])
            ->assertStatus(422);
        $this->sendPost('auth/login', ['email' => $ordinary->email, 'password' => self::PASSWORD, 'realm' => 'platform'])
            ->assertStatus(422);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_web_platform_login_requires_csrf_and_fresh_mfa(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $this->postJson('/api/v1/platform/auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertStatus(419);
        $this->withSession(['_token' => 'synthetic-csrf-token', 'mfa_verified' => true, 'step_up_at' => time()]);
        $old = session()->getId();
        $this->sendPost('platform/auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJson(['mfa_required' => true]);
        $this->assertNotSame($old, session()->getId());
        $this->assertSame('platform', session()->get('web_login_realm'));
        $this->assertFalse(session()->get('mfa_verified'));
        $this->assertNull(session()->get('step_up_at'));
        $this->sendPost('platform/organizations', ['name' => 'Synthetic', 'email' => 'admin@example.test',
            'request_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_web_realm_route_boundaries_are_enforced_after_mfa(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $ordinary = $this->user();
        $this->signIn($ordinary);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->sendPost('platform/organizations', ['name' => 'Synthetic', 'email' => $ordinary->email,
            'request_key' => (string) Str::uuid()])->assertForbidden();

        $this->signIn($platform);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->getJson('/api/v1/organizations/'.(string) Str::ulid())->assertForbidden();
        $this->sendPost('invitations/accept', [])->assertForbidden();

        $this->sendPost('platform/organizations', ['name' => 'Realm test', 'email' => $ordinary->email,
            'request_key' => (string) Str::uuid()])->assertCreated();
    }

    public function test_web_realm_rejects_legacy_session_and_revoked_platform_identity(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $this->signIn($platform);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->signIn($platform);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->getJson('/api/v1/auth/me')->assertOk();
        DB::connection('owner')->table('platform_role_assignments')->where('user_id', $platform->id)
            ->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->sendPost('auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertStatus(422);
        $this->sendPost('platform/auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertStatus(422);
    }

    public function test_web_realm_rejects_organization_session_after_platform_grant(): void
    {
        $this->setWebLoginRealm(true);
        $ordinary = $this->user();
        $this->sendPost('auth/login', ['email' => $ordinary->email, 'password' => self::PASSWORD])
            ->assertOk();
        $this->assertSame('organization', session()->get('web_login_realm'));
        $this->getJson('/api/v1/auth/me')->assertOk();
        DB::connection('owner')->table('platform_role_assignments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $ordinary->id, 'role_key' => 'super_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_web_realm_rollback_requires_a_new_session(): void
    {
        $this->setWebLoginRealm(true);
        $ordinary = $this->user();
        $this->sendPost('auth/login', ['email' => $ordinary->email, 'password' => self::PASSWORD])
            ->assertOk();
        $this->setWebLoginRealm(false);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_mfa_enrollment_confirmation_and_recovery_are_one_time(): void
    {
        $u = $this->user();
        $u->mfa_confirmed_at = null;
        $u->mfa_secret = null;
        $u->save();
        $u->refresh();
        $this->signIn($u, false);
        $secret = $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertOk()->json('secret');
        $code = (new Google2FA)->getCurrentOtp($secret);
        $codes = $this->sendPost('auth/mfa/confirm', ['code' => $code])->assertOk()->json('recovery_codes');
        $this->assertCount(8, $codes);
        $fresh = $u->fresh();
        $this->assertSame((int) $u->security_version + 1, (int) $fresh->security_version);
        $this->assertSame((int) $fresh->security_version, session()->get('security_version'));
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJson(['mfa_verified' => true]);
        $this->assertNotContains($codes[0], $fresh->recovery_codes);
        $this->assertFalse(app(Mfa::class)->verify($fresh, $code));
        $this->assertTrue(app(Mfa::class)->verify($fresh, $codes[0]));
        $this->assertFalse(app(Mfa::class)->verify($fresh, $codes[0]));
    }

    public function test_mfa_challenge_blocks_invalid_and_replayed_totp(): void
    {
        $u = $this->user();
        $this->signIn($u, false);
        $this->sendPost('auth/mfa/challenge', ['code' => 'wrong'])->assertStatus(422);
        $code = (new Google2FA)->getCurrentOtp(Crypt::decryptString($u->mfa_secret));
        $this->sendPost('auth/mfa/challenge', ['code' => $code])->assertNoContent();
        $this->sendPost('auth/mfa/challenge', ['code' => $code])->assertStatus(422);
    }

    public function test_revocation_status_and_absolute_expiration_fail_closed(): void
    {
        $u = $this->user();
        $this->signIn($u);
        $this->withSession(['security_version' => 0]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->signIn($u);
        $this->withSession(['authenticated_at' => time() - 30000]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        DB::connection('owner')->table('users')->where('id', $u->id)->update(['status' => 'suspended']);
        $u->refresh();
        $this->signIn($u);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_password_reset_is_single_use_and_revokes_sessions(): void
    {
        $u = $this->user();
        $token = Password::createToken($u);
        $d = ['email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456', 'password_confirmation' => 'NewSynthetic!Password456'];
        $this->sendPost('auth/reset-password', $d)->assertNoContent();
        $this->assertSame(2, (int) $u->fresh()->security_version);
        $this->assertTrue(Hash::check($d['password'], $u->fresh()->password));
        $this->sendPost('auth/reset-password', $d)->assertStatus(422);
    }

    public function test_platform_provisioning_is_idempotent_and_tenant_user_is_denied(): void
    {
        $platform = $this->user(true);
        $admin = $this->user();
        $this->signIn($platform);
        $d = ['name' => 'Lab', 'email' => $admin->email, 'request_key' => (string) Str::uuid()];
        $org = $this->sendPost('platform/organizations', $d)->assertCreated()->json('organization_id');
        $this->sendPost('platform/organizations', $d)->assertCreated()->assertJson(['organization_id' => $org]);
        $this->sendPost('platform/organizations', array_replace($d, ['name' => 'changed']))->assertStatus(409);
        $this->signIn($admin);
        $this->sendPost('platform/organizations', array_replace($d, ['request_key' => (string) Str::uuid()]))->assertForbidden();
    }

    public function test_cross_tenant_api_and_platform_implicit_access_are_denied(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        $b = $this->user();
        [$oa] = $this->provision($p, $a);
        [$ob] = $this->provision($p, $b);
        $this->signIn($a);
        $this->getJson('/api/v1/organizations/'.$oa)->assertOk();
        $this->getJson('/api/v1/organizations/'.$ob)->assertForbidden();
        $this->signIn($p);
        $this->getJson('/api/v1/organizations/'.$oa)->assertForbidden();
        $this->assertSame(0, DB::table('organization_memberships')->count());
    }

    private function enableTeamPilot(): void
    {
        $this->setWebLoginRealm(true);
        config(['laboratory_workspace_directory.enabled' => true, 'laboratory_workspace_directory.team' => true]);
        DB::connection('owner')->table('permissions')->insertOrIgnore([
            ['key' => 'laboratory.team.summary'], ['key' => 'laboratory.invitations.summary'], ['key' => 'laboratory.deputy.read'],
        ]);
    }

    private function enterLab(User $actor, bool $mfa = true): void
    {
        $this->signIn($actor, $mfa);
        $this->withSession(['web_login_realm' => 'organization']);
    }

    private function teamPost(string $url, array $input): TestResponse
    {
        return $this->withSession(['_token' => 'synthetic-csrf-token'])
            ->postJson($url, $input, ['X-CSRF-TOKEN' => 'synthetic-csrf-token']);
    }

    public function test_team_manager_gate_pending_invitations_and_replay(): void
    {
        $operator = $this->user(true);
        $manager = $this->user();
        [$org, $self] = $this->provision($operator, $manager);
        [$other] = $this->provision($operator, $this->user());
        $base = 'http://127.0.0.1/api/v1/organizations/';
        $team = $base.$org.'/laboratory-team';
        $send = $team.'/invitations';
        $invite = ['email' => 'person@example.test', 'revision' => 0, 'confirm' => true];
        $this->getJson($team)->assertUnauthorized();
        $this->setWebLoginRealm(true);
        $this->enterLab($manager);
        $this->getJson($team)->assertNotFound();
        $this->enableTeamPilot();
        $this->enterLab($manager, false);
        $this->getJson($team)->assertForbidden();
        $this->teamPost($send, $invite)->assertForbidden();
        $this->signIn($operator);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->getJson($team)->assertForbidden();
        $this->teamPost($send, $invite)->assertForbidden();
        $this->enterLab($manager);
        $this->getJson($team, ['X-Forwarded-For' => '127.0.0.1'])->assertNotFound();
        $this->getJson($team.'?members=bad')->assertUnprocessable();
        $this->getJson($team.'?user_id='.$manager->id)->assertUnprocessable();
        $this->getJson($base.$other.'/laboratory-team')->assertForbidden();
        $this->teamPost($base.$other.'/laboratory-team/invitations', $invite)->assertForbidden();
        $this->getJson($team)->assertOk()->assertJsonPath('manager', true)->assertJsonPath('team.active', 0)
            ->assertJsonPath('invitations.issued', 0)->assertDontSee($manager->email);
        $this->postJson($send, $invite)->assertStatus(419);
        $this->teamPost($base.$org.'/invitations', ['email' => 'someone@example.org', 'role' => 'staff'])->assertNotFound();
        $this->withSession(['step_up_at' => time() - 600]);
        $this->teamPost($send, $invite)->assertForbidden()->assertHeader('X-LI-Step-Up', 'required');
        $this->enterLab($manager);
        foreach ([['role' => 'organization_admin'], ['email' => 'someone@example.org'], ['confirm' => false],
            ['organization_id' => $other], ['platform_role' => 'super_admin']] as $bad) {
            $this->teamPost($send, $bad + $invite)->assertUnprocessable();
        }
        $this->teamPost($team.'/members/'.$self, ['action' => 'pause', 'version' => 1, 'confirm' => true])->assertForbidden();
        $id = $this->teamPost($send, $invite)->assertCreated()->assertDontSee('token')->json('id');
        $this->teamPost($send, $invite)->assertConflict();
        $this->teamPost($send, ['revision' => 1] + $invite)->assertConflict();
        $this->getJson($team)->assertOk()->assertJsonPath('pending.rows.0.id', $id)
            ->assertJsonPath('invitations.pending', 1)->assertDontSee($invite['email'])->assertDontSee('recipient_hash');
        $cancel = $send.'/'.$id.'/cancel';
        $payload = ['version' => 1, 'confirm' => true];
        $this->teamPost($cancel, ['version' => 2] + $payload)->assertConflict();
        $this->teamPost($cancel, $payload)->assertNoContent();
        $this->teamPost($cancel, $payload)->assertConflict();
        $this->teamPost($send, $invite)->assertConflict();
        $this->getJson($team)->assertJsonPath('invitations.pending', 0);
        $owner = DB::connection('owner');
        $this->assertSame(1, $owner->table('organization_invitations')->where('organization_id', $org)
            ->where('role_key', 'staff')->count());
        $this->assertSame(1, $owner->table('audit_events')->where('organization_id', $org)
            ->where('event', 'laboratory.invitation.cancelled')->count());
    }

    public function test_deputy_is_an_explicit_scoped_read_only_grant_and_revocation_is_live(): void
    {
        $operator = $this->user(true);
        $manager = $this->user();
        $staff = $this->user();
        [$org, $administrator] = $this->provision($operator, $manager);
        [$other] = $this->provision($operator, $this->user());
        $owner = DB::connection('owner');
        $this->enableTeamPilot();
        $base = 'http://127.0.0.1/api/v1/organizations/';
        $team = $base.$org.'/laboratory-team';
        $send = $team.'/invitations';
        $this->enterLab($manager);
        $input = ['email' => $staff->email, 'revision' => 0, 'confirm' => true];
        $id = $this->teamPost($send, $input)->assertCreated()->json('id');
        $token = json_decode(Crypt::decryptString($owner->table('notification_outbox')->where('id', $id)
            ->value('encrypted_payload')), true, 8, JSON_THROW_ON_ERROR)['token'];
        $this->enterLab($staff);
        $membership = $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])
            ->assertCreated()->json('membership_id');
        $member = $team.'/members/'.$membership;
        $grant = ['version' => 1, 'action' => 'reports', 'team' => false, 'invitations' => false,
            'deputy' => true, 'confirm' => true];
        $this->teamPost($member, $grant)->assertForbidden();
        $this->enterLab($manager);
        $this->teamPost($member, ['deputy' => 'true'] + $grant)->assertUnprocessable();
        $this->teamPost($member, ['staff.invite' => true] + $grant)->assertUnprocessable();
        $this->teamPost($team.'/members/'.$administrator, $grant)->assertForbidden();
        $this->teamPost($member, $grant)->assertNoContent();
        $this->teamPost($member, $grant)->assertConflict();
        $this->getJson($team)->assertOk()->assertJsonPath('members.rows.0.deputy', true);

        sleep(1);
        $this->enterLab($staff);
        $this->getJson($team)->assertOk()->assertJsonPath('deputy', true)->assertJsonPath('manager', false)
            ->assertJsonPath('team.active', 1)->assertJsonPath('invitations.accepted', 1)
            ->assertJsonPath('members.rows.0.reference', strtoupper(substr($membership, -8)))
            ->assertJsonMissingPath('members.rows.0.email')->assertJsonMissingPath('members.rows.0.id')
            ->assertJsonMissingPath('pending')->assertDontSee($manager->email)->assertDontSee($staff->email);
        $this->getJson($team.'?invitations='.$id)->assertForbidden();
        $this->getJson($base.$other.'/laboratory-team')->assertForbidden();
        $this->teamPost($send, $input)->assertForbidden();
        $this->teamPost($send.'/'.$id.'/cancel', ['version' => 1, 'confirm' => true])->assertForbidden();
        $this->teamPost($member, ['version' => 2] + $grant)->assertForbidden();
        $this->teamPost($member, ['version' => 2, 'confirm' => true, 'action' => 'pause'])->assertForbidden();

        $role = $owner->table('roles')->where('organization_id', $org)->where('key', 'laboratory_deputy')->value('id');
        $this->assertFalse($owner->table('roles')->where('id', $role)->value('delegable'));
        $owner->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => 'staff.invite']);
        $this->getJson($team)->assertForbidden();
        $this->teamPost($send, $input)->assertForbidden();
        $owner->table('role_permissions')->where('role_id', $role)->where('permission_key', 'staff.invite')->delete();

        $this->enterLab($manager);
        $this->teamPost($member, ['version' => 2, 'deputy' => false] + $grant)->assertNoContent();
        $this->enterLab($staff);
        $this->withSession(['authenticated_at' => time() - 120]);
        $this->getJson($team)->assertForbidden();
        sleep(1);
        $this->enterLab($staff);
        $this->getJson($team)->assertOk()->assertJsonMissingPath('deputy')->assertJsonMissingPath('members')
            ->assertJsonMissingPath('team')->assertJsonMissingPath('invitations');
    }

    public function test_team_reports_are_opt_in_rechecked_and_limited_to_one_lab(): void
    {
        $operator = $this->user(true);
        $manager = $this->user();
        $staff = $this->user();
        [$org] = $this->provision($operator, $manager);
        [$other] = $this->provision($operator, $staff);
        $owner = DB::connection('owner');
        $this->enableTeamPilot();
        $base = 'http://127.0.0.1/api/v1/organizations/';
        $team = $base.$org.'/laboratory-team';
        $send = $team.'/invitations';
        $invite = ['email' => $staff->email, 'revision' => 0, 'confirm' => true];
        $this->enterLab($manager);
        $id = $this->teamPost($send, $invite)->assertCreated()->json('id');
        $token = json_decode(Crypt::decryptString($owner->table('notification_outbox')->where('id', $id)
            ->value('encrypted_payload')), true, 8, JSON_THROW_ON_ERROR)['token'];
        $this->enterLab($staff);
        $accept = ['organization_id' => $org, 'token' => $token];
        $membership = $this->sendPost('invitations/accept', $accept)->assertCreated()->json('membership_id');
        $member = $team.'/members/'.$membership;
        $change = ['version' => 1, 'action' => 'reports', 'team' => true, 'invitations' => false, 'confirm' => true];
        $this->getJson($team)->assertOk()->assertJsonPath('manager', false)->assertJsonMissingPath('team')
            ->assertJsonMissingPath('invitations')->assertJsonMissingPath('members')->assertJsonMissingPath('pending');
        $this->teamPost($send, $invite)->assertForbidden();
        $this->teamPost($send.'/'.$id.'/cancel', ['version' => 1, 'confirm' => true])->assertForbidden();
        $this->teamPost($member, $change)->assertForbidden();
        $this->teamPost($base.$other.'/laboratory-team/members/'.$membership, $change)->assertForbidden();
        $this->enterLab($manager);
        $this->getJson($team)->assertOk()->assertJsonPath('members.rows.0.email', $staff->email)
            ->assertJsonPath('members.rows.0.team', false)->assertJsonPath('team.active', 1)->assertDontSee($token);
        $this->teamPost($member, ['staff.invite' => true] + $change)->assertUnprocessable();
        $this->teamPost($member, ['team' => 'true'] + $change)->assertUnprocessable();
        $this->teamPost($member, $change)->assertNoContent();
        $this->teamPost($member, $change)->assertConflict();
        $this->enterLab($staff);
        $this->withSession(['authenticated_at' => time() - 120]);
        $this->getJson($team)->assertForbidden()->assertHeader('X-LI-Sign-In', 'required');
        $this->getJson($base.$other.'/laboratory-team')->assertOk()->assertJsonPath('manager', true);
        // Authenticate strictly after the membership timestamp's whole-second boundary.
        sleep(1);
        $this->enterLab($staff);
        $this->getJson($team)->assertOk()->assertJsonPath('team.active', 1)->assertJsonMissingPath('invitations')
            ->assertJsonMissingPath('members')->assertDontSee($manager->email);
        $this->teamPost($send, $invite)->assertForbidden();
        $this->enterLab($manager);
        $this->teamPost($member, ['version' => 2, 'action' => 'pause', 'confirm' => true])->assertNoContent();
        $this->getJson($team)->assertJsonPath('team.paused', 1)->assertJsonPath('members.rows.0.team', false);
        $this->enterLab($staff);
        $this->getJson($team)->assertForbidden();
        $this->getJson($base.$org)->assertForbidden();
        $this->getJson($base.$other)->assertOk();
        $this->enterLab($manager);
        $this->teamPost($member, ['version' => 3] + $change)->assertConflict();
        $this->teamPost($member, ['version' => 3, 'action' => 'resume', 'confirm' => true])->assertNoContent();
        $this->enterLab($staff);
        $this->withSession(['authenticated_at' => time() - 120]);
        $this->getJson($team)->assertForbidden();
        sleep(1);
        $this->enterLab($staff);
        $this->getJson($team)->assertOk()->assertJsonMissingPath('team')->assertJsonMissingPath('invitations');
        $this->assertSame(4, $owner->table('organization_memberships')->where('id', $membership)->value('authz_version'));
        $this->assertSame(1, $owner->table('audit_events')->where('target_id', $membership)
            ->where('event', 'laboratory.team.granted')->count());
        $this->assertSame(1, $owner->table('audit_events')->where('target_id', $membership)
            ->where('event', 'laboratory.team.removed')->count());
    }

    public function test_invitation_cannot_import_a_changed_role_or_mutate_a_mixed_assignment(): void
    {
        $operator = $this->user(true);
        $manager = $this->user();
        $employee = $this->user();
        [$org] = $this->provision($operator, $manager);
        $owner = DB::connection('owner');
        $this->enableTeamPilot();
        $team = 'http://127.0.0.1/api/v1/organizations/'.$org.'/laboratory-team';
        $this->enterLab($manager);
        $id = $this->teamPost($team.'/invitations', [
            'email' => $employee->email, 'revision' => 0, 'confirm' => true,
        ])->assertCreated()->json('id');
        $payload = json_decode(Crypt::decryptString($owner->table('notification_outbox')->where('id', $id)
            ->value('encrypted_payload')), true, 8, JSON_THROW_ON_ERROR);
        $role = $owner->table('roles')->where('organization_id', $org)->where('key', 'staff')->value('id');
        $owner->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => 'staff.invite']);
        $this->enterLab($employee);
        $accept = ['organization_id' => $org, 'token' => $payload['token']];
        $this->sendPost('invitations/accept', $accept)->assertForbidden();
        $this->assertNull($owner->table('organization_invitations')->where('id', $id)->value('consumed_at'));
        $owner->table('role_permissions')->where('role_id', $role)->where('permission_key', 'staff.invite')->delete();
        $membership = $this->sendPost('invitations/accept', $accept)->assertCreated()->json('membership_id');
        $owner->table('role_assignments')->insert([
            'id' => (string) Str::ulid(), 'organization_id' => $org, 'membership_id' => $membership,
            'role_id' => $owner->table('roles')->where('organization_id', $org)->where('key', 'organization_admin')->value('id'),
            'module_key' => 'laboratory', 'granted_by_user_id' => $manager->id,
        ]);
        $this->enterLab($manager);
        $this->getJson($team)->assertOk()->assertJsonPath('team.active', 0)->assertDontSee($employee->email);
        $this->teamPost($team.'/members/'.$membership, ['action' => 'pause', 'confirm' => true, 'version' => 1])->assertForbidden();
    }

    public function test_simultaneous_staff_invitations_have_one_envelope_and_a_single_winner(): void
    {
        $manager = $this->user();
        [$org] = $this->provision($this->user(true), $manager);
        $this->enableTeamPilot();
        $owner = DB::connection('owner');
        $children = [];
        $environment = [
            'PATH' => (string) getenv('PATH'), 'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'),
            'MAIL_MAILER' => 'array', 'DB_DATABASE' => 'li_test', 'DB_USERNAME' => 'li_app',
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_PASSWORD' => config('database.connections.pgsql.password'), 'DB_SSLMODE' => 'disable',
            'LI_WEB_REALM_SEPARATION_ENABLED' => 'true', 'LABORATORY_WORKSPACE_DIRECTORY_ENABLED' => 'true',
            'LABORATORY_TEAM_PILOT_ENABLED' => 'true', 'SESSION_DRIVER' => 'array',
        ];
        $owner->beginTransaction();
        try {
            $owner->table('organizations')->where('id', $org)->lockForUpdate()->first();
            for ($i = 0; $i < 2; $i++) {
                $pipes = [];
                $child = proc_open([PHP_BINARY, __DIR__.'/../Support/team_invite_worker.php'],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
                $this->assertIsResource($child);
                $children[] = [$child, $pipes];
                fwrite($pipes[0], json_encode([$manager->id, $org], JSON_THROW_ON_ERROR));
                fclose($pipes[0]);
            }
            $limit = microtime(true) + 1.6;
            do {
                $owner->select('SELECT pg_stat_clear_snapshot()');
                $waiting = $owner->selectOne("SELECT count(*) AS total FROM pg_stat_activity
                    WHERE datname = current_database() AND usename = 'li_app' AND wait_event_type = 'Lock'
                    AND query LIKE '%organizations%'")->total;
                if ((int) $waiting === 2) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $limit);
            $owner->commit();
            $this->assertSame(2, (int) $waiting, 'Both real issuers must wait for the same organization.');
            $outcomes = [];
            foreach ($children as [$child, $pipes]) {
                stream_set_timeout($pipes[1], 8);
                $outcomes[] = stream_get_contents($pipes[1]);
            }
            sort($outcomes);
            $this->assertSame(['201', '409'], $outcomes);
            $this->assertSame(1, $owner->table('organization_invitations as i')
                ->join('notification_outbox as n', 'n.id', '=', 'i.id')->where('i.organization_id', $org)
                ->where('i.role_key', 'staff')->count());
        } finally {
            if ($owner->transactionLevel()) {
                $owner->rollBack();
            }
            foreach ($children as [$child, $pipes]) {
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($child);
            }
        }
    }

    public function test_manager_cursor_excludes_foreign_staff_and_suspended_memberships(): void
    {
        $manager = $this->user();
        $operator = $this->user(true);
        [$org] = $this->provision($operator, $manager);
        [$other] = $this->provision($operator, $this->user());
        $this->enableTeamPilot();
        $this->enterLab($manager);
        $team = 'http://127.0.0.1/api/v1/organizations/'.$org.'/laboratory-team';
        $owner = DB::connection('owner');
        $hash = Hash::make(self::PASSWORD);
        for ($i = 0; $i < 28; $i++) {
            $tenant = $i === 27 ? $other : $org;
            $user = (string) Str::ulid();
            $id = (string) Str::ulid();
            $owner->table('users')->insert(['id' => $user, 'email' => strtolower($user).'@example.test',
                'password' => $hash, 'status' => 'active', 'email_verified_at' => now()]);
            $owner->table('organization_memberships')->insert([
                'id' => $id, 'organization_id' => $tenant, 'user_id' => $user, 'created_at' => now(),
                'status' => $i === 26 ? 'suspended' : 'active',
            ]);
            $owner->table('role_assignments')->insert([
                'id' => (string) Str::ulid(), 'membership_id' => $id, 'organization_id' => $tenant,
                'role_id' => $owner->table('roles')->where('organization_id', $tenant)->where('key', 'staff')->value('id'),
                'module_key' => 'laboratory', 'granted_by_user_id' => $manager->id,
            ]);
        }
        $first = $this->getJson($team)->assertOk()->assertJsonPath('team.active', 26)
            ->assertJsonCount(25, 'members.rows')->json('members');
        $this->assertSame($first['rows'][24]['id'], $first['next']);
        $last = $this->getJson($team.'?members='.$first['next'])->assertOk()
            ->assertJsonCount(1, 'members.rows')->assertJsonPath('members.next', null)->json('members.rows.0.id');
        $this->assertNotContains($last, array_column($first['rows'], 'id'));
    }

    public function test_laboratory_workspace_requires_its_own_verified_organization_session(): void
    {
        $operator = $this->user(true);
        $manager = $this->user();
        $otherManager = $this->user();
        [$laboratory] = $this->provision($operator, $manager);
        [$otherLaboratory] = $this->provision($operator, $otherManager);
        $workspace = '/laboratory/workspace?organization=';
        $this->get($workspace.$laboratory)->assertUnauthorized();

        $this->signIn($manager);
        $this->get($workspace.$laboratory)->assertNotFound();

        $this->setWebLoginRealm(true);
        $this->signIn($manager, false);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->get($workspace.$laboratory)->assertForbidden();
        $this->signIn($manager);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->get($workspace.$laboratory)->assertOk()
            ->assertSee('Synthetic lab')->assertSee('نشط')->assertDontSee($manager->email)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($workspace.$otherLaboratory)->assertForbidden()->assertDontSee('Synthetic lab');
        $this->get('/laboratory/workspace?organization%5B%5D=not-an-id')->assertNotFound();

        $this->signIn($operator);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->get($workspace.$laboratory)->assertForbidden()->assertDontSee('Synthetic lab');
    }

    public function test_laboratory_directory_projects_only_current_laboratory_memberships(): void
    {
        $owner = DB::connection('owner');
        $operator = $this->user(true);
        $manager = $this->user();
        $otherManager = $this->user();
        [$first] = $this->provision($operator, $manager);
        [$second] = $this->provision($operator, $manager);
        [$foreign] = $this->provision($operator, $otherManager);
        $owner->table('organizations')->where('id', $first)->update(['display_name' => 'Synthetic lab A']);
        $owner->table('organizations')->where('id', $second)->update(['display_name' => 'Synthetic lab B']);
        $owner->table('organizations')->where('id', $foreign)->update(['display_name' => 'Unrelated test lab']);
        $path = '/laboratory/workspaces';
        $this->setWebLoginRealm(true);
        $this->get($path)->assertUnauthorized();

        $this->signIn($manager, false);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->get($path)->assertForbidden();
        $this->signIn($manager);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->get($path)->assertNotFound();
        config(['laboratory_workspace_directory.enabled' => true]);
        $this->get($path)->assertStatus(503);

        $owner->statement('GRANT USAGE ON SCHEMA laboratory_workspace TO li_app');
        $owner->statement('GRANT EXECUTE ON FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text) TO li_app');
        try {
            $this->get($path)->assertOk()->assertSee('Synthetic lab A')->assertSee('Synthetic lab B')
                ->assertDontSee('Unrelated test lab')->assertDontSee($foreign)->assertDontSee($manager->email)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($path.'?after%5B%5D=invalid')->assertNotFound();
            $firstById = strcmp($first, $second) < 0 ? 'Synthetic lab A' : 'Synthetic lab B';
            $secondById = $firstById === 'Synthetic lab A' ? 'Synthetic lab B' : 'Synthetic lab A';
            $this->get($path.'?after='.min($first, $second))->assertOk()
                ->assertDontSee($firstById)->assertSee($secondById)->assertDontSee('Unrelated test lab');
            $owner->table('organization_memberships')->where('organization_id', $second)
                ->where('user_id', $manager->id)->update(['status' => 'suspended']);
            $this->get($path)->assertOk()->assertSee('Synthetic lab A')->assertDontSee('Synthetic lab B');
            $this->get('/laboratory/workspace?organization='.$second)->assertForbidden();

            $this->signIn($operator);
            $this->withSession(['web_login_realm' => 'platform']);
            $this->get($path)->assertForbidden();
        } finally {
            $owner->statement('REVOKE EXECUTE ON FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text) FROM li_app');
            $owner->statement('REVOKE USAGE ON SCHEMA laboratory_workspace FROM li_app');
        }
    }

    public function test_invitation_recipient_replay_and_admin_escalation(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        $b = $this->user();
        [$org] = $this->provision($p, $a);
        $this->signIn($a);
        $this->sendPost('organizations/'.$org.'/invitations', ['email' => $b->email, 'role' => 'organization_admin'])->assertStatus(422);
        $this->sendPost('organizations/'.$org.'/invitations', ['email' => $b->email, 'role' => 'staff'])->assertCreated();
        $row = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->orderByDesc('id')->first();
        $token = json_decode(Crypt::decryptString($row->encrypted_payload), true)['token'];
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertStatus(422);
        $this->signIn($b);
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertCreated();
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertStatus(422);
    }

    public function test_role_foreign_key_prevents_cross_tenant_assignment(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        $b = $this->user();
        [$oa,$ma] = $this->provision($p, $a);
        [$ob] = $this->provision($p, $b);
        $role = DB::connection('owner')->table('roles')->where('organization_id', $ob)->first();
        $this->expectException(QueryException::class);
        (new LaravelTenantTransaction(DB::connection()))->run($oa, fn () => DB::table('role_assignments')->insert(['id' => (string) Str::ulid(), 'organization_id' => $oa, 'membership_id' => $ma, 'role_id' => $role->id, 'granted_by_user_id' => $p->id]));
    }

    public function test_audit_is_append_only_and_runtime_cannot_read_it(): void
    {
        $this->expectException(QueryException::class);
        DB::table('audit_events')->get();
    }

    public function test_owner_cannot_modify_audit_without_explicit_ddl(): void
    {
        $this->expectException(QueryException::class);
        DB::connection('owner')->statement('DELETE FROM audit_events');
    }

    public function test_tenant_context_is_cleaned_up_after_exception(): void
    {
        try {
            (new LaravelTenantTransaction(DB::connection()))->run((string) Str::ulid(), function () {
                throw new \RuntimeException('synthetic');
            });
        } catch (\RuntimeException) {
        }
        $this->assertContains(DB::selectOne("SELECT current_setting('li.organization_id',true) AS tenant")->tenant, [null, '']);
    }

    public function test_audit_failure_never_grants_login_or_mfa(): void
    {
        $u = $this->user();
        DB::connection('owner')->statement('REVOKE INSERT ON audit_events FROM li_app');
        try {
            $this->sendPost('auth/login', ['email' => $u->email, 'password' => self::PASSWORD])->assertStatus(500);
            $this->assertGuest();
            $this->signIn($u, false);
            $code = (new Google2FA)->getCurrentOtp(Crypt::decryptString($u->mfa_secret));
            $this->sendPost('auth/mfa/challenge', ['code' => $code])->assertStatus(500);
            $this->assertFalse(session()->get('mfa_verified'));
            $this->assertSame(0, (int) $u->fresh()->mfa_last_step);
        } finally {
            DB::connection('owner')->statement('GRANT INSERT ON audit_events TO li_app');
        }
    }

    public function test_recovery_requests_are_uniform_encrypted_and_asynchronous(): void
    {
        $u = $this->user();
        DB::table('recovery_requests')->delete();
        $a = $this->sendPost('auth/forgot-password', ['email' => $u->email])->assertStatus(202);
        $b = $this->sendPost('auth/forgot-password', ['email' => 'unknown@example.test'])->assertStatus(202);
        $this->assertSame($a->json(), $b->json());
        $this->assertSame(2, DB::table('recovery_requests')->count());
        $this->assertStringNotContainsString($u->email, DB::table('recovery_requests')->first()->encrypted_email);
        \Illuminate\Support\Facades\Notification::fake();
        $this->artisan('identity:deliver-recovery')->assertSuccessful();
        \Illuminate\Support\Facades\Notification::assertSentTo($u, \Illuminate\Auth\Notifications\ResetPassword::class);
        \Illuminate\Support\Facades\Notification::assertCount(1);
        $this->assertTrue(DB::table('password_reset_tokens')->where('email', $u->email)->exists());
        $this->assertSame(0, DB::table('recovery_requests')->count());
    }

    public function test_invitation_registration_cannot_activate_without_mfa(): void
    {
        $p = $this->user(true);
        $email = Str::lower(Str::random(14)).'@example.test';
        $org = app(Provisioning::class)->create($p, (string) Str::uuid(), 'New lab', $email);
        $out = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->first();
        $token = json_decode(Crypt::decryptString($out->encrypted_payload), true)['token'];
        $this->sendPost('invitations/register', ['organization_id' => $org, 'email' => $email, 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertCreated();
        $this->sendPost('auth/login', ['email' => $email, 'password' => self::PASSWORD])->assertOk();
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertForbidden();
        $secret = $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertOk()->json('secret');
        $this->sendPost('auth/mfa/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk();
        // HTTP tests reuse the application; a real request reloads the user via its guard.
        Auth::forgetGuards();
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertCreated();
        $this->getJson('/api/v1/organizations/'.$org)->assertOk();
    }

    public function test_suspended_member_and_disabled_module_are_denied_immediately(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        [$org,$member] = $this->provision($p, $a);
        $this->signIn($a);
        $this->getJson('/api/v1/organizations/'.$org)->assertOk();
        DB::connection('owner')->table('organization_modules')->where('organization_id', $org)->update(['status' => 'disabled']);
        $this->getJson('/api/v1/organizations/'.$org)->assertForbidden();
        DB::connection('owner')->table('organization_modules')->where('organization_id', $org)->update(['status' => 'enabled']);
        DB::connection('owner')->table('organization_memberships')->where('id', $member)->update(['status' => 'suspended']);
        $this->getJson('/api/v1/organizations/'.$org)->assertForbidden();
    }

    public function test_branch_restriction_cannot_authorize_organization_wide_access(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        [$org,$member] = $this->provision($p, $a);
        $branch = (string) Str::ulid();
        DB::connection('owner')->table('branches')->insert(['id' => $branch, 'organization_id' => $org, 'name' => 'Branch']);
        DB::connection('owner')->table('role_assignments')->where('membership_id', $member)->update(['branch_id' => $branch]);
        $this->signIn($a);
        $this->getJson('/api/v1/organizations/'.$org)->assertForbidden();
    }

    public function test_invitation_cannot_register_an_account_after_issuer_suspension_and_restoration(): void
    {
        $issuer = $this->user(true);
        $email = Str::lower(Str::random(16)).'@example.test';
        $org = app(Provisioning::class)->create($issuer, (string) Str::uuid(), 'Laboratory', $email);
        $owner = DB::connection('owner');
        $out = $owner->table('notification_outbox')->where('organization_id', $org)->first();
        $token = json_decode(Crypt::decryptString($out->encrypted_payload), true)['token'];
        $owner->table('users')->where('id', $issuer->id)->update(['status' => 'suspended']);
        $owner->table('users')->where('id', $issuer->id)->update(['status' => 'active']);

        $this->sendPost('invitations/register', [
            'organization_id' => $org, 'email' => $email, 'token' => $token,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertStatus(422);
        $this->assertFalse($owner->table('users')->where('email', $email)->exists());
    }

    public function test_platform_renews_only_matching_pending_admin_invitation_once(): void
    {
        $this->setWebLoginRealm(true);
        $operator = $this->user(true);
        $recipient = $this->user();
        $org = app(Provisioning::class)->create($operator, (string) Str::uuid(), 'Lab', $recipient->email);
        $owner = DB::connection('owner');
        $invitations = $owner->table('organization_invitations')->where('organization_id', $org);
        $old = $invitations->value('id');
        $invitations->update(['inviter_security_version' => null]);
        $this->signIn($operator);
        $this->withSession(['web_login_realm' => 'platform']);
        $endpoint = 'platform/organizations/renew-admin-invitation';
        $body = ['organization_id' => $org, 'email' => $recipient->email];
        $this->sendPost($endpoint, ['organization_id' => $org, 'email' => 'other@example.test'])->assertStatus(409);
        $this->withSession(['step_up_at' => 0]);
        $this->sendPost($endpoint, $body)->assertForbidden()->assertHeader('X-LI-Step-Up', 'required');
        $code = (new Google2FA)->getCurrentOtp(Crypt::decryptString($operator->mfa_secret));
        $this->sendPost('auth/mfa/challenge', ['code' => $code])->assertNoContent();
        $this->sendPost($endpoint, $body)->assertNoContent();
        $this->sendPost($endpoint, $body)->assertNoContent();
        $this->assertNotNull((clone $invitations)->where('id', $old)->value('revoked_at'));
        $this->assertSame(1, (clone $invitations)->whereNull('revoked_at')->count());
        $this->assertSame(2, $owner->table('notification_outbox')->where('organization_id', $org)->count());
        $this->assertSame('pending_activation', $owner->table('organizations')->where('id', $org)->value('status'));
    }

    public function test_pending_lab_admin_can_renew_exhausted_delivery_once_for_old_and_new_outbox_ids(): void
    {
        $operator = $this->user(true);
        $owner = DB::connection('owner');
        $service = app(Provisioning::class);
        foreach ([false, true] as $historical) {
            $recipient = $this->user();
            $org = $service->create($operator, (string) Str::uuid(), 'Lab', $recipient->email);
            $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
            $old = (clone $outbox)->value('id');
            if ($historical) {
                $legacyId = (string) Str::ulid();
                (clone $outbox)->where('id', $old)->update(['id' => $legacyId]);
                $old = $legacyId;
            }
            (clone $outbox)->update(['attempts' => 4]);
            $service->renewAdminInvitation($operator, $org, $recipient->email);
            $this->assertSame(1, (clone $outbox)->count());
            (clone $outbox)->update(['attempts' => 5]);
            $service->renewAdminInvitation($operator, $org, $recipient->email);
            $service->renewAdminInvitation($operator, $org, $recipient->email);
            $this->assertSame(2, (clone $outbox)->count());
            $this->assertNotNull((clone $outbox)->where('id', $old)->value('discarded_at'));
            $this->assertSame(1, (clone $outbox)->whereNull('discarded_at')->where('attempts', 0)->count());
            $this->assertSame(1, $owner->table('organization_invitations')->where('organization_id', $org)->whereNull('revoked_at')->count());
        }
    }

    public function test_invitation_delivery_discards_superseded_link_and_dispatches_replacement(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test']);
        $issuer = $this->user(true);
        $recipient = $this->user();
        $service = app(Provisioning::class);
        $org = $service->create($issuer, (string) Str::uuid(), 'Laboratory', $recipient->email);
        $owner = DB::connection('owner');
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        $old = (clone $outbox)->value('id');
        $owner->table('organization_invitations')->where('organization_id', $org)->update(['expires_at' => now()->subMinute()]);
        $service->renewAdminInvitation($issuer, $org, $recipient->email);
        // Order the superseded fixture first, independent of generator timing.
        // Keep the original random suffix while sorting before current-time ULIDs.
        $firstId = '0000000000'.substr($old, 10);
        (clone $outbox)->where('id', $old)->update(['id' => $firstId]);
        $old = $firstId;
        $committedBeforeSend = false;
        app('events')->listen(\Illuminate\Mail\Events\MessageSending::class, function () use ($outbox, $old, &$committedBeforeSend): void {
            // The owner connection sees only committed changes from the worker.
            $committedBeforeSend = (clone $outbox)->where('id', $old)->value('discarded_at') !== null;
        });
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $before = $transport->messages()->count();
        $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
        $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
        $this->assertTrue($committedBeforeSend);
        $this->assertSame($before + 1, $transport->messages()->count());
        $discarded = (clone $outbox)->where('id', $old)->first();
        $this->assertNotNull($discarded->discarded_at);
        $this->assertNull($discarded->sent_at);
        $this->assertSame('{}', Crypt::decryptString($discarded->encrypted_payload));
        $this->assertSame(1, (clone $outbox)->whereNotNull('sent_at')->count());
    }


    public function test_invitation_delivery_holds_claim_when_accepted_mail_is_not_acknowledged(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test']);
        $issuer = $this->user(true);
        $recipient = $this->user();
        $service = app(Provisioning::class);
        $org = $service->create($issuer, (string) Str::uuid(), 'Laboratory', $recipient->email);
        $owner = DB::connection('owner');
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        (clone $outbox)->update(['attempts' => 4]);
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $before = $transport->messages()->count();
        $visibleClaim = false;
        app('events')->listen(\Illuminate\Mail\Events\MessageSent::class, function () use ($outbox, &$visibleClaim): void {
            $visibleClaim = DB::transactionLevel() === 0 && (clone $outbox)->whereNotNull('delivery_started_at')->exists();
            throw new \RuntimeException('Synthetic acknowledgement interruption.');
        });
        $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
        $this->assertTrue($visibleClaim);
        $this->assertSame($before + 1, $transport->messages()->count());
        $reference = (clone $outbox)->value('delivery_reference');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/D', $reference);
        $message = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame($reference, $message->getHeaders()->get('X-LI-Delivery-Reference')->getBodyAsString());
        $this->assertNull((clone $outbox)->value('sent_at'));
        $this->assertNotNull((clone $outbox)->value('delivery_started_at'));
        $this->assertSame(5, (int) (clone $outbox)->value('attempts'));
        (clone $outbox)->update(['available_at' => now()->subMinute(), 'delivery_started_at' => now()->subMinutes(2)]);
        $this->artisan('identity:deliver-invitations', ['organization' => $org])
            ->expectsOutput('Unresolved invitation delivery requires operator reconciliation.')->assertExitCode(0);
        $service->renewAdminInvitation($issuer, $org, $recipient->email);
        $this->assertSame($before + 1, $transport->messages()->count());
        $this->assertSame(1, (clone $outbox)->count());
        $this->assertSame(1, $owner->table('organization_invitations')->where('organization_id', $org)->count());
    }

    public function test_invitation_delivery_retries_only_when_mail_preparation_fails_before_transport(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test']);
        $issuer = $this->user(true);
        $recipient = $this->user();
        $org = app(Provisioning::class)->create($issuer, (string) Str::uuid(), 'Laboratory', $recipient->email);
        $outbox = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org);
        $manager = app('mail.manager');
        // Invalid transport configuration fails before the message callback,
        // so no transport could accept the message in this invocation.
        config(['mail.mailers.array.transport' => 'invalid-synthetic-transport']);
        $manager->purge('array');
        $this->artisan('identity:deliver-invitations', ['organization' => $org])
            ->expectsOutput('Invitation not sent; retry retained.')->assertExitCode(0);
        $this->assertSame(1, (int) (clone $outbox)->value('attempts'));
        $reference = (clone $outbox)->value('delivery_reference');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/D', $reference);
        $this->assertNull((clone $outbox)->value('delivery_started_at'));
        $this->assertNull((clone $outbox)->value('sent_at'));
        (clone $outbox)->update(['available_at' => now()->subSecond()]);
        config(['mail.mailers.array.transport' => 'array']);
        $manager->purge('array');
        $transport = $manager->mailer('array')->getSymfonyTransport();
        $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
        $this->assertSame(1, $transport->messages()->count());
        $this->assertNotNull((clone $outbox)->value('sent_at'));
        $this->assertNull((clone $outbox)->value('delivery_started_at'));
        $this->assertSame($reference, (clone $outbox)->value('delivery_reference'));
    }



    public function test_postmark_invitation_metadata_is_opt_in_and_never_added_in_production(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test']);
        $issuer = $this->user(true);
        $service = app(Provisioning::class);
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $original = app()->environment();
        foreach ([['testing', false], ['testing', true], ['production', true]] as $i => [$environment, $enabled]) {
            config(['mail.invitation_postmark_metadata' => $enabled]);
            $org = $service->create($issuer, (string) Str::uuid(), 'Synthetic lab', "postmark-{$i}@example.test");
            try {
                app()->instance('env', $environment);
                $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
            } finally {
                app()->instance('env', $original);
            }

            $headers = $transport->messages()->last()->getOriginalMessage()->getHeaders();
            $reference = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->value('delivery_reference');
            $this->assertSame($reference, $headers->get('X-LI-Delivery-Reference')->getBodyAsString());
            if ($enabled && $environment === 'testing') {
                $this->assertSame($reference, $headers->get('X-PM-Metadata-li-delivery-ref')->getBodyAsString());
                $this->assertSame('None', $headers->get('X-PM-TrackLinks')->getBodyAsString());
                $this->assertSame('false', $headers->get('X-PM-TrackOpens')->getBodyAsString());
            } else {
                $this->assertFalse($headers->has('X-PM-Metadata-li-delivery-ref'));
                $this->assertFalse($headers->has('X-PM-TrackLinks'));
                $this->assertFalse($headers->has('X-PM-TrackOpens'));
            }
        }
    }

    public function test_held_invitation_report_is_bounded_tenant_scoped_and_read_only(): void
    {
        $issuer = $this->user(true);
        $service = app(Provisioning::class);
        $org = $service->create($issuer, (string) Str::uuid(), 'Lab one', 'hold-one@example.test');
        $other = $service->create($issuer, (string) Str::uuid(), 'Lab two', 'hold-two@example.test');
        $owner = DB::connection('owner');
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        $reference = str_repeat('a', 32);
        (clone $outbox)->update(['delivery_started_at' => now()->subMinutes(5), 'delivery_reference' => $reference, 'attempts' => 2]);
        $original = (clone $outbox)->first();
        $owner->table('notification_outbox')->where('organization_id', $other)
            ->update(['delivery_started_at' => now()->subMinutes(10), 'delivery_reference' => str_repeat('b', 32), 'attempts' => 1]);

        // An older held row without a reference is still visible; a fresh claim is not.
        $copy = (array) $original;
        $legacyId = (string) Str::ulid();
        $owner->table('notification_outbox')->insert(array_replace($copy, [
            'id' => $legacyId, 'delivery_started_at' => now()->subMinutes(3), 'delivery_reference' => null,
        ]));
        $owner->table('notification_outbox')->insert(array_replace($copy, [
            'id' => (string) Str::ulid(), 'delivery_started_at' => now(), 'delivery_reference' => str_repeat('c', 32),
        ]));
        $worker = app(\App\Services\InvitationDelivery::class);
        $short = $worker->unresolvedReport($org, 1);
        $this->assertTrue($short['has_more']);
        $expected = ['reference' => $reference, 'started_at' => (string) $original->delivery_started_at, 'attempts' => 2];
        $this->assertSame([$expected], $short['rows']);
        $full = $worker->unresolvedReport($org, 1000);
        $this->assertFalse($full['has_more']);
        $this->assertSame([$reference, 'legacy:'.$legacyId], array_column($full['rows'], 'reference'));
        $this->artisan('identity:review-invitation-deliveries', ['organization' => $org, '--limit' => 1])
            ->expectsTable(['Delivery reference', 'Started at', 'Attempts'], [array_values($expected)])
            ->expectsOutput('Additional held deliveries exist; use --after for the next page.')
            ->assertExitCode(0);
        $this->assertEquals($original, (clone $outbox)->where('id', $original->id)->first());
    }

    public function test_held_invitation_report_can_reach_later_pages_with_tied_times(): void
    {
        $issuer = $this->user(true);
        $service = app(Provisioning::class);
        $org = $service->create($issuer, (string) Str::uuid(), 'Lab one', 'page-one@example.test');
        $other = $service->create($issuer, (string) Str::uuid(), 'Lab two', 'page-two@example.test');
        $owner = DB::connection('owner');
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        $original = (array) (clone $outbox)->first();
        $heldSince = now()->subMinutes(5);
        $fixtures = [];
        $expected = [];
        $idPrefix = substr((string) Str::ulid(), 0, 22);
        for ($index = 0; $index < 103; $index++) {
            // Deterministic distinct canonical ULIDs, sharing the same claim time.
            $id = $idPrefix.sprintf('%04d', $index);
            $reference = sprintf('%032x', $index);
            $expected[] = $reference;
            $fixtures[] = array_replace($original, ['id' => $id, 'delivery_started_at' => $heldSince, 'delivery_reference' => $reference]);
        }
        $owner->table('notification_outbox')->insert(array_reverse($fixtures));
        $owner->table('notification_outbox')->where('organization_id', $other)->update([
            'delivery_started_at' => $heldSince, 'delivery_reference' => str_repeat('f', 32),
        ]);

        $worker = app(\App\Services\InvitationDelivery::class);
        $first = $worker->unresolvedReport($org, 1000);
        $this->assertSame(array_slice($expected, 0, 100), array_column($first['rows'], 'reference'));
        $this->assertTrue($first['has_more']);
        $this->assertIsString($first['next_cursor']);

        // Closing the cursor's boundary row must not make the next page unreachable.
        (clone $outbox)->where('id', $fixtures[99]['id'])->update(['discarded_at' => now()]);
        $next = $worker->unresolvedReport($org, 100, $first['next_cursor']);
        $this->assertSame(array_slice($expected, 100), array_column($next['rows'], 'reference'));
        $this->assertFalse($next['has_more']);
        $this->assertNull($next['next_cursor']);

        $this->artisan('identity:review-invitation-deliveries', ['organization' => $org, '--after' => $first['next_cursor']])
            ->expectsTable(['Delivery reference', 'Started at', 'Attempts'], array_map('array_values', $next['rows']))
            ->assertExitCode(0);
        $this->artisan('identity:review-invitation-deliveries', ['organization' => $other, '--after' => $first['next_cursor']])
            ->expectsOutput('Invalid invitation report cursor.')->assertExitCode(1);
        $this->artisan('identity:review-invitation-deliveries', ['organization' => $org, '--after' => 'invalid-cursor'])
            ->expectsOutput('Invalid invitation report cursor.')->assertExitCode(1);
    }

    public function test_terminal_invitation_hold_closure_is_audited_and_never_resends(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test', 'mail.invitation_hold_closure' => true]);
        $issuer = $this->user(true);
        $service = app(Provisioning::class);
        $org = $service->create($issuer, (string) Str::uuid(), 'Lab one', 'closure-one@example.test');
        $other = $service->create($issuer, (string) Str::uuid(), 'Lab two', 'closure-two@example.test');
        $owner = DB::connection('owner');
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        $reference = str_repeat('a', 32);
        $hold = ['delivery_started_at' => now()->subMinutes(5), 'delivery_reference' => $reference, 'attempts' => 2];
        (clone $outbox)->update($hold);
        $original = (clone $outbox)->first();
        $expectedMailCount = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
        $audit = $owner->table('audit_events')->where('organization_id', $org)->where('target_id', $original->id)
            ->where('event', 'invitation.delivery_hold_closed_terminal');
        $worker = app(\App\Services\InvitationDelivery::class);
        $this->assertFalse($worker->closeTerminalHold($other, $reference));
        $this->assertFalse($worker->closeTerminalHold($org, $reference)); // Still active.
        $this->assertEquals($original, (clone $outbox)->first());
        $this->assertFalse((clone $audit)->exists());

        $owner->table('organization_invitations')->where('organization_id', $org)->update(['expires_at' => now()->subMinutes(2)]);
        $this->assertFalse($worker->closeTerminalHold($org, "legacy:".$original->id));
        (clone $outbox)->update(['delivery_started_at' => now()]);
        $this->assertFalse($worker->closeTerminalHold($org, $reference)); // Too recent.
        (clone $outbox)->update($hold);

        $args = ['organization' => $org, 'reference' => $reference];
        $this->artisan('identity:close-invitation-hold', $args + ['--no-interaction' => true])->assertExitCode(1);
        $this->artisan('identity:close-invitation-hold', $args)
            ->expectsConfirmation('Close this terminal invitation hold without claiming delivery or resending?', 'no')->assertExitCode(1);
        $this->assertNull((clone $outbox)->value('discarded_at'));

        $this->artisan('identity:close-invitation-hold', $args)
            ->expectsConfirmation('Close this terminal invitation hold without claiming delivery or resending?', 'yes')
            ->expectsOutput('Invitation hold closed and audited. No mail was sent.')->assertExitCode(0);
        $closed = (clone $outbox)->first();
        $this->assertNotNull($closed->discarded_at);
        $this->assertSame($original->delivery_started_at, $closed->delivery_started_at);
        $this->assertSame($reference, $closed->delivery_reference);
        $this->assertNull($closed->sent_at);
        $this->assertSame('{}', Crypt::decryptString($closed->encrypted_payload));
        $this->assertFalse($worker->closeTerminalHold($org, $reference));
        $this->assertSame(1, (clone $audit)->count());
        $this->assertSame([], $worker->unresolvedReport($org, 50)['rows']);
        $this->artisan('identity:deliver-invitations', ['organization' => $org])->assertExitCode(0);
        $this->assertSame($expectedMailCount, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count());
    }

    public function test_invitation_hold_closure_gates_legacy_and_ambiguous_references(): void
    {
        $issuer = $this->user(true);
        $org = app(Provisioning::class)->create($issuer, (string) Str::uuid(), 'Lab legacy', 'closure-legacy@example.test');
        $owner = DB::connection('owner');
        $owner->table('organization_invitations')->where('organization_id', $org)->update(['revoked_at' => now()]);
        $outbox = $owner->table('notification_outbox')->where('organization_id', $org);
        $reference = str_repeat('b', 32);
        (clone $outbox)->update(['delivery_started_at' => now()->subMinutes(5), 'delivery_reference' => $reference]);
        $row = (clone $outbox)->first();
        $otherId = (string) Str::ulid();
        $owner->table('notification_outbox')->insert(array_replace((array) $row, ['id' => $otherId]));
        $worker = app(\App\Services\InvitationDelivery::class);

        $this->assertFalse($worker->closeTerminalHold($org, $reference)); // Off by default.
        config(['mail.invitation_hold_closure' => true]);
        $this->assertFalse($worker->closeTerminalHold($org, $reference)); // Two matches.
        (clone $outbox)->where('id', $otherId)->update(['delivery_started_at' => now()]);
        $this->assertFalse($worker->closeTerminalHold($org, $reference)); // A fresh duplicate is still ambiguous.
        (clone $outbox)->where('id', $row->id)->update(['delivery_reference' => null]);
        $legacy = 'legacy:'.$row->id;
        $originalEnv = app()->environment();
        try {
            app()->instance('env', 'production');
            $this->assertFalse($worker->closeTerminalHold($org, $legacy));
        } finally {
            app()->instance('env', $originalEnv);
        }
        $this->assertTrue($worker->closeTerminalHold($org, $legacy));
        $this->assertNull((clone $outbox)->where('id', $otherId)->value('discarded_at'));
    }

    public function test_unbound_historical_invitation_cannot_activate_laboratory(): void
    {
        $issuer = $this->user(true);
        $recipient = $this->user();
        $org = app(Provisioning::class)->create($issuer, (string) Str::uuid(), 'Laboratory', $recipient->email);
        $owner = DB::connection('owner');
        $out = $owner->table('notification_outbox')->where('organization_id', $org)->first();
        $token = json_decode(Crypt::decryptString($out->encrypted_payload), true)['token'];
        $owner->table('organization_invitations')->where('organization_id', $org)->update(['inviter_security_version' => null]);
        $this->signIn($recipient);
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertStatus(422);
        $this->assertSame('pending_activation', $owner->table('organizations')->where('id', $org)->value('status'));
    }

    public function test_expired_and_revoked_invites_are_rejected(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        $org = app(Provisioning::class)->create($p, (string) Str::uuid(), 'lab', $a->email);
        $out = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->first();
        $token = json_decode(Crypt::decryptString($out->encrypted_payload), true)['token'];
        DB::connection('owner')->table('organization_invitations')->where('organization_id', $org)->update(['expires_at' => now()->subMinute()]);
        $this->signIn($a);
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertStatus(422);
        DB::connection('owner')->table('organization_invitations')->where('organization_id', $org)->update(['expires_at' => now()->addHour(), 'revoked_at' => now()]);
        $this->sendPost('invitations/accept', ['organization_id' => $org, 'token' => $token])->assertStatus(422);
    }

    public function test_last_admin_removal_is_denied_and_staff_revocation_takes_effect(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        $b = $this->user();
        [$org,$admin] = $this->provision($p, $a);
        $this->signIn($a);
        $this->deleteJson('/api/v1/organizations/'.$org.'/memberships/'.$admin, [], ['X-CSRF-TOKEN' => 'synthetic-csrf-token'])->assertForbidden();
        $this->sendPost('organizations/'.$org.'/invitations', ['email' => $b->email, 'role' => 'staff'])->assertCreated();
        $out = DB::connection('owner')->table('notification_outbox')->where('organization_id', $org)->orderByDesc('id')->first();
        $token = json_decode(Crypt::decryptString($out->encrypted_payload), true)['token'];
        $member = app(Provisioning::class)->accept($b, $org, $token);
        $this->deleteJson('/api/v1/organizations/'.$org.'/memberships/'.$member, [], ['X-CSRF-TOKEN' => 'synthetic-csrf-token'])->assertNoContent();
        $this->signIn($b);
        $this->getJson('/api/v1/organizations/'.$org)->assertForbidden();
    }

    public function test_stale_mfa_and_mass_assignment_cannot_provision(): void
    {
        $p = $this->user(true);
        $this->signIn($p);
        $this->withSession(['step_up_at' => time() - 400]);
        $d = ['name' => 'lab', 'email' => 'admin@example.test', 'request_key' => (string) Str::uuid()];
        $this->sendPost('platform/organizations', $d)->assertForbidden();
        $this->withSession(['step_up_at' => time()]);
        $this->sendPost('platform/organizations', $d + ['modules' => ['pharmacy'], 'role' => 'super_admin'])->assertStatus(422);
    }

    public function test_session_revoke_all_invalidates_current_and_other_sessions(): void
    {
        $u = $this->user();
        $this->signIn($u);
        $this->sendPost('auth/sessions/revoke-all', ['password' => self::PASSWORD])->assertNoContent();
        $this->assertSame(2, (int) $u->fresh()->security_version);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_password_reset_wins_against_a_waiting_login_rehash(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $owner->beginTransaction();
        $owner->table('users')->where('id', $u->id)->lockForUpdate()->first();
        $environment = array_merge(getenv(), ['APP_ENV' => 'testing', 'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'DB_DATABASE' => config('database.connections.pgsql.database'), 'DB_USERNAME' => 'li_app', 'DB_PASSWORD' => config('database.connections.pgsql.password'), 'DB_SSLMODE' => 'disable']);
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/login_worker.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode(['email' => $u->email, 'password' => self::PASSWORD], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        try {
            $deadline = microtime(true) + 1.5;
            $waiting = false;
            while (microtime(true) < $deadline) {
                $owner->select('SELECT pg_stat_clear_snapshot()');
                $waiting = (bool) $owner->selectOne("SELECT EXISTS(SELECT 1 FROM pg_stat_activity WHERE usename='li_app' AND wait_event_type='Lock' AND query LIKE '%users%') AS waiting")->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue($waiting, 'Login must serialize with password reset using a real row lock.');
            $newHash = Hash::make('Replaced!SyntheticPassword123');
            $owner->table('users')->where('id', $u->id)->update(['password' => $newHash, 'security_version' => 2]);
            $owner->commit();
            $this->assertSame('422', stream_get_contents($pipes[1]));
            $this->assertSame($newHash, $u->fresh()->password);
        } finally {
            if ($owner->transactionLevel()) {
                $owner->rollBack();
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    }

    public function test_production_rejects_insecure_runtime_configuration(): void
    {
        $this->app->instance('env', 'production');
        $this->getJson('/api/v1/auth/csrf')->assertStatus(503);
    }

    public function test_logout_invalidates_session_even_when_audit_fails(): void
    {
        $u = $this->user();
        $this->signIn($u);
        DB::connection('owner')->statement('REVOKE INSERT ON audit_events FROM li_app');
        try {
            $this->sendPost('auth/logout')->assertStatus(500);
            $this->assertGuest();
            $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        } finally {
            DB::connection('owner')->statement('GRANT INSERT ON audit_events TO li_app');
        }
    }

    public function test_privileged_service_rechecks_stale_identity_inside_transaction(): void
    {
        $p = $this->user(true);
        $a = $this->user();
        [$org] = $this->provision($p, $a);
        DB::connection('owner')->table('users')->where('id', $a->id)->increment('security_version');
        try {
            app(TenantAccess::class)->run($a, $org, 'staff.invite', fn () => $this->fail('Stale actor reached mutation callback'));
            $this->fail('Stale actor was authorized');
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
        DB::connection('owner')->table('users')->where('id', $p->id)->increment('security_version');
        try {
            app(Provisioning::class)->create($p, (string) Str::uuid(), 'denied', $a->email);
            $this->fail('Stale platform actor was authorized');
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
    }

    public function test_account_pages_are_rtl_local_assets_and_not_cacheable(): void
    {
        foreach (['/identity', '/invitation', '/reset-password'] as $path) {
            $response = $this->get($path)->assertOk();
            $response->assertSee('lang="ar" dir="rtl"', false)->assertSee('/identity/account.js', false);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString("frame-ancestors 'none'",$response->headers->get('Content-Security-Policy'));
        }
    }
    public function test_platform_sign_in_page_is_gated_and_separate(): void
    {
        $this->setWebLoginRealm(false);
        $this->get('/platform/sign-in')->assertNotFound();
        $this->setWebLoginRealm(true);
        $response = $this->get('/platform/sign-in')->assertOk();
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('data-endpoint="platform/auth/login"', false)
            ->assertSee('method="post"', false)
            ->assertSee('/identity/platform-account.js', false)
            ->assertDontSee('data-endpoint="invitations/register"', false)
            ->assertDontSee('data-endpoint="auth/login"', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get('/identity')->assertOk()
            ->assertDontSee('/platform/sign-in', false)
            ->assertDontSee('platform/auth/login', false);
    }
    public function test_platform_dashboard_requires_platform_realm_and_mfa(): void
    {
        $this->setWebLoginRealm(true);
        $this->get('/platform/dashboard')->assertUnauthorized();
        $ordinary = $this->user();
        $this->signIn($ordinary);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->get('/platform/dashboard')->assertForbidden();
        $platform = $this->user(true);
        $this->signIn($platform, false);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->get('/platform/dashboard')->assertForbidden();
        $this->signIn($platform);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->get('/platform/dashboard')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Diamond')->assertSee('غير متصل بعد')
            ->assertSeeText('مقبول بانتظار التفعيل')->assertSeeText('تبدأ مدة الاشتراك عند تفعيل وصول المدير');
        DB::connection('owner')->table('platform_role_assignments')->where('user_id', $platform->id)->update(['revoked_at' => now()]);
        $this->get('/platform/dashboard')->assertUnauthorized();
    }

    public function test_platform_dashboard_cannot_open_in_legacy_mode(): void
    {
        $this->setWebLoginRealm(false);
        $this->signIn($this->user(true));
        $this->get('/platform/dashboard')->assertNotFound();
    }
    public function test_unified_landing_is_public_and_does_not_expose_administration(): void
    {
        foreach ([false, true] as $enabled) {
            $this->setWebLoginRealm($enabled);
            $response = $this->get('/')->assertOk()
                ->assertSee('lang="ar" dir="rtl"', false)
                ->assertSee('id="laboratory"', false)
                ->assertSee('id="pharmacy"', false)
                ->assertSee('id="doctor"', false)
                ->assertSee('/landing/styles.css', false)
                ->assertSee('الدخول غير متاح حالياً')
                ->assertDontSee('/platform/', false)
                ->assertDontSee('/identity', false)
                ->assertDontSee('<form', false)
                ->assertDontSee('<input', false);
            $this->assertSame(2, substr_count((string) $response->getContent(), '<button type="button" disabled>'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        }
    }
    public function test_account_forms_fail_closed_without_javascript(): void
    {
        $this->setWebLoginRealm(true);
        foreach (['/identity', '/invitation', '/reset-password', '/platform/sign-in'] as $path) {
            $response = $this->get($path)->assertOk()->assertSee('<noscript>', false);
            $html = (string) $response->getContent();
            preg_match_all('/<form\\b[^>]*>.*?<\\/form>/s', $html, $forms);
            $this->assertNotEmpty($forms[0]);
            foreach ($forms[0] as $form) {
                $this->assertStringContainsString('method="post"', $form);
                $this->assertMatchesRegularExpression('/action="\\/api\\/v1\\/[a-z\\/-]+"/', $form);
                $this->assertStringContainsString('name="_token"', $form);
                $this->assertMatchesRegularExpression('/<button\\b[^>]*\\bdisabled\\b/', $form);
            }
        }
    }
    public function test_password_reset_rejects_suspended_identity_even_with_valid_token(): void
    {
        $u = $this->user();
        $token = Password::createToken($u);
        $original = $u->password;
        DB::connection('owner')->table('users')->where('id', $u->id)->update(['status' => 'suspended']);
        $d = ['email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456', 'password_confirmation' => 'NewSynthetic!Password456'];
        $this->sendPost('auth/reset-password', $d)->assertStatus(422);
        $this->assertSame($original, $u->fresh()->password);
        $this->assertSame((int) $u->security_version + 1, (int) $u->fresh()->security_version);
        $this->assertSame('suspended', $u->fresh()->status);
    }

    public function test_platform_password_reset_preserves_confirmed_mfa_and_realm_boundary(): void
    {
        $this->setWebLoginRealm(true);
        $u = $this->user(true);
        $u->mfa_pending_secret = Crypt::encryptString((new Google2FA)->generateSecretKey(32));
        $u->recovery_codes = [hash('sha256', Str::random(32))];
        $u->save();
        $secret = $u->mfa_secret;
        $codes = $u->recovery_codes;
        $token = Password::createToken($u);
        $d = ['email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456', 'password_confirmation' => 'NewSynthetic!Password456'];
        $this->sendPost('auth/reset-password', $d)->assertNoContent();
        $fresh = $u->fresh();
        $this->assertSame((int) $u->security_version + 1, (int) $fresh->security_version);
        $this->assertSame($secret, $fresh->mfa_secret);
        $this->assertSame($codes, $fresh->recovery_codes);
        $this->assertNotNull($fresh->mfa_confirmed_at);
        $this->assertNull($fresh->mfa_pending_secret);
        $login = ['email' => $u->email, 'password' => $d['password']];
        $this->sendPost('auth/login', $login)->assertStatus(422);
        $this->sendPost('platform/auth/login', $login)->assertOk()->assertJson(['mfa_required' => true, 'mfa_enrolled' => true]);
        $this->getJson('/platform/dashboard')->assertForbidden();
    }
    public function test_scoped_recovery_storage_is_inactive_and_runtime_cannot_read_it(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $row = ['user_id' => $u->id, 'realm' => 'organization', 'security_version' => 1,
            'token_hash' => Hash::make(Str::random(64)), 'issued_at' => now(), 'expires_at' => now()->addMinutes(29)];
        $owner->table('scoped_recovery_tokens')->insert($row);
        $this->assertSame(1, $owner->table('scoped_recovery_tokens')->where('user_id', $u->id)->count());
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'scoped_recovery_tokens', 'SELECT') AS allowed")->allowed);
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'scoped_recovery_tokens', 'INSERT') AS allowed")->allowed);
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'scoped_recovery_tokens', 'UPDATE') AS allowed")->allowed);
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'scoped_recovery_tokens', 'DELETE') AS allowed")->allowed);
    }

    public function test_scoped_recovery_storage_rejects_invalid_binding_and_lifetime(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $row = ['user_id' => $u->id, 'realm' => 'organization', 'security_version' => 1,
            'token_hash' => Hash::make(Str::random(64)), 'issued_at' => now(), 'expires_at' => now()->addMinutes(29)];
        foreach ([
            ['realm' => 'invalid'],
            ['security_version' => 0],
            ['user_id' => (string) Str::ulid()],
            ['expires_at' => now()->addMinutes(31)],
            ['expires_at' => now()->subMinute()],
            ['token_hash' => ''],
        ] as $invalid) {
            try {
                $owner->table('scoped_recovery_tokens')->insert(array_replace($row, $invalid));
                $this->fail('Invalid scoped recovery row accepted.');
            } catch (QueryException $exception) {
                $this->assertContains((string) $exception->getCode(), ['23514', '23503']);
            }
        }
        $owner->table('scoped_recovery_tokens')->insert($row);
        $owner->table('scoped_recovery_tokens')->insert(array_replace($row, ['realm' => 'platform']));
        $this->expectException(QueryException::class);
        $owner->table('scoped_recovery_tokens')->insert($row);
    }
    public function test_scoped_recovery_service_binds_realm_and_consumes_token_once(): void
    {
        // Explicit synthetic owner connection only; do not expand runtime grants.
        $u = $this->user(true);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $service = new \App\Services\ScopedRecoveryTokens;
            $this->assertNull($service->issue($u->email, 'organization'));
            $token = $service->issue($u->email, 'platform');
            $this->assertIsString($token);
            $row = DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->first();
            $this->assertNotSame($token, $row->token_hash);
            $this->assertTrue(Hash::check($token, $row->token_hash));
            $this->assertNull($service->issue($u->email, 'platform'));
            $password = 'NewSynthetic!Password456';
            $this->assertFalse($service->redeem($u->email, 'organization', $token, $password));
            $this->assertFalse($service->redeem($u->email, 'platform', str_repeat('0', 64), $password));
            $this->assertTrue($service->redeem($u->email, 'platform', $token, $password));
            $this->assertFalse($service->redeem($u->email, 'platform', $token, $password));
            $fresh = User::findOrFail($u->id);
            $this->assertSame((int) $u->security_version + 1, (int) $fresh->security_version);
            $this->assertSame($u->mfa_secret, $fresh->mfa_secret);
            $this->assertTrue(Hash::check($password, $fresh->password));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_service_rejects_stale_version_and_expired_token(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $service = new \App\Services\ScopedRecoveryTokens;
            $token = $service->issue($u->email, 'organization');
            $this->assertIsString($token);
            DB::table('users')->where('id', $u->id)->increment('security_version');
            $password = 'NewSynthetic!Password456';
            $this->assertFalse($service->redeem($u->email, 'organization', $token, $password));
            DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->update([
                'security_version' => 2, 'recovery_generation' => (int) User::findOrFail($u->id)->recovery_generation,
                'issued_at' => now()->subMinutes(31), 'expires_at' => now()->subMinute(),
            ]);
            $this->assertFalse($service->redeem($u->email, 'organization', $token, $password));
            $this->assertSame($u->password, User::findOrFail($u->id)->password);
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_recovery_generation_invalidates_restored_account_state(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $service = new \App\Services\ScopedRecoveryTokens;
            $token = $service->issue($u->email, 'organization');
            $this->assertIsString($token);
            $generation = (int) User::findOrFail($u->id)->recovery_generation;
            DB::table('users')->where('id', $u->id)->update(['status' => 'suspended']);
            DB::table('users')->where('id', $u->id)->update(['status' => 'active']);
            $this->assertSame($generation + 2, (int) User::findOrFail($u->id)->recovery_generation);
            $this->assertFalse($service->redeem($u->email, 'organization', $token, 'NewSynthetic!Password456'));
            DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->delete();
            $token = $service->issue($u->email, 'organization');
            $this->assertIsString($token);
            DB::table('users')->where('id', $u->id)->update(['email' => Str::lower(Str::random(16)).'@example.test']);
            DB::table('users')->where('id', $u->id)->update(['email' => $u->email]);
            $this->assertFalse($service->redeem($u->email, 'organization', $token, 'NewSynthetic!Password456'));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_generation_invalidates_revoked_then_restored_platform_role(): void
    {
        $u = $this->user(true);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $service = new \App\Services\ScopedRecoveryTokens;
            $token = $service->issue($u->email, 'platform');
            $this->assertIsString($token);
            $generation = (int) User::findOrFail($u->id)->recovery_generation;
            DB::table('platform_role_assignments')->where('user_id', $u->id)->update(['revoked_at' => now()]);
            DB::table('platform_role_assignments')->where('user_id', $u->id)->update(['revoked_at' => null]);
            $this->assertSame($generation + 2, (int) User::findOrFail($u->id)->recovery_generation);
            $this->assertFalse($service->redeem($u->email, 'platform', $token, 'NewSynthetic!Password456'));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_recovery_api_is_disabled_by_default(): void
    {
        $this->setWebLoginRealm(true);
        $this->sendPost('auth/scoped-recovery/request', ['email' => 'disabled@example.test'])->assertNotFound();
        $this->sendPost('platform/auth/scoped-recovery/reset', ['email' => 'disabled@example.test'])->assertNotFound();
    }

    public function test_scoped_recovery_request_is_uniform_and_realm_is_server_selected(): void
    {
        $u = $this->user(true);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        try {
            $a = $this->sendPost('platform/auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $b = $this->sendPost('platform/auth/scoped-recovery/request', ['email' => Str::lower(Str::random(16)).'@example.test'])->assertStatus(202);
            $this->assertSame($a->json(), $b->json());
            $rows = DB::table('scoped_recovery_requests')->orderByDesc('id')->limit(2)->get();
            $this->assertCount(2, $rows);
            $payloads = $rows->map(fn ($row) => json_decode(Crypt::decryptString($row->encrypted_payload), true, 512, JSON_THROW_ON_ERROR));
            $this->assertTrue($payloads->contains(fn ($payload) => $payload['email'] === $u->email && $payload['realm'] === 'platform'));
            foreach ($rows as $row) {
                $this->assertStringNotContainsString($u->email, $row->encrypted_payload);
            }
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email, 'realm' => 'platform'])->assertStatus(422);
            $this->assertFalse(DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->exists());
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_api_rejects_wrong_realm_and_preserves_mfa(): void
    {
        $u = $this->user(true);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        try {
            $token = (new \App\Services\ScopedRecoveryTokens)->issue($u->email, 'platform');
            $this->assertIsString($token);
            $data = ['email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456', 'password_confirmation' => 'NewSynthetic!Password456'];
            $this->sendPost('auth/scoped-recovery/reset', $data)->assertStatus(422);
            $this->sendPost('platform/auth/scoped-recovery/reset', $data)->assertNoContent();
            $fresh = User::findOrFail($u->id);
            $this->assertSame($u->mfa_secret, $fresh->mfa_secret);
            $this->assertSame((int) $u->security_version + 1, (int) $fresh->security_version);
            $this->assertGuest();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_recovery_worker_retries_same_token_and_fences_old_lease(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true, 'foundation.frontend_url' => 'https://example.test']);
        try {
            // The scoped queue is synthetic and isolated from the legacy queue.
            DB::table('scoped_recovery_requests')->delete();
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $this->assertTrue($worker->prepareOne());
            $first = $worker->claimOne();
            $this->assertNotNull($first);
            $this->assertNull($worker->claimOne());
            $worker->finish($first['id'], $first['lease'], false);
            DB::table('scoped_recovery_requests')->where('id', $first['id'])->update(['available_at' => now()->subSecond()]);
            $second = $worker->claimOne();
            $this->assertNotNull($second);
            $this->assertSame($first['token'], $second['token']);
            $this->assertNotSame($first['lease'], $second['lease']);
            $worker->finish($first['id'], $first['lease'], true);
            $this->assertTrue(DB::table('scoped_recovery_requests')->where('id', $first['id'])->exists());
            $worker->deliver($second);
            $this->assertFalse(DB::table('scoped_recovery_requests')->where('id', $first['id'])->exists());
            $this->assertTrue(app(\App\Services\ScopedRecoveryTokens::class)->isCurrent($u->email, 'organization', $second['token']));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_worker_discards_ineligible_and_stale_delivery(): void
    {
        $u = $this->user(true);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        try {
            DB::table('scoped_recovery_requests')->delete();
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $this->assertTrue($worker->prepareOne());
            $this->assertSame(0, DB::table('scoped_recovery_requests')->count());
            $this->sendPost('platform/auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $this->assertTrue($worker->prepareOne());
            DB::table('platform_role_assignments')->where('user_id', $u->id)->update(['revoked_at' => now()]);
            $this->assertNull($worker->claimOne());
            $this->assertSame(0, DB::table('scoped_recovery_requests')->count());
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_recovery_pages_are_disabled_by_default(): void
    {
        $this->setWebLoginRealm(true);
        foreach (['/recovery/request', '/recovery/reset', '/platform/recovery/request', '/platform/recovery/reset'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_scoped_recovery_pages_keep_form_and_links_in_the_server_realm(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        foreach (['' => '/identity', '/platform' => '/platform/sign-in'] as $prefix => $login) {
            foreach (['request', 'reset'] as $mode) {
                $response = $this->get($prefix.'/recovery/'.$mode)
                    ->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertHeader('Referrer-Policy', 'no-referrer')
                    ->assertSee('method="post"', false)
                    ->assertSee('action="/api/v1'.$prefix.'/auth/scoped-recovery/'.$mode.'"', false)
                    ->assertSee('href="'.$login.'"', false)
                    ->assertSee('name="_token"', false)
                    ->assertSee('disabled', false)
                    ->assertSee('/identity/scoped-recovery.js', false)
                    ->assertDontSee('name="token"', false)
                    ->assertDontSee('name="realm"', false);
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
                if ($prefix === '') {
                    $response->assertDontSee('/platform/', false);
                } else {
                    $response->assertDontSee('action="/api/v1/auth/scoped-recovery/', false);
                }
            }
        }
        $this->get('/')->assertOk()->assertDontSee('/platform/recovery/', false);
    }
    public function test_unified_recovery_pilot_links_only_the_correct_realm(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        $this->get('/')->assertOk()->assertSee('href="/identity"', false)
            ->assertDontSee('/platform/', false)->assertSee('التسجيل غير متاح حالياً');
        $this->get('/identity')->assertOk()->assertSee('href="/recovery/request"', false)
            ->assertDontSee('/platform/', false)->assertDontSee('action="/api/v1/auth/forgot-password"', false)
            ->assertDontSee('action="/api/v1/auth/reset-password"', false);
        $this->get('/platform/sign-in')->assertOk()->assertSee('href="/platform/recovery/request"', false);
        config(['foundation.scoped_recovery_test_enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee('href="/identity"', false);
        $this->get('/identity')->assertOk()->assertSee('action="/api/v1/auth/forgot-password"', false);
        $this->get('/platform/sign-in')->assertOk()->assertDontSee('/platform/recovery/', false);
    }

    public function test_unified_recovery_pilot_denies_legacy_redemption_and_delivery(): void
    {
        $u = $this->user(true);
        $token = Password::createToken($u);
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        $this->get('/reset-password')->assertNotFound();
        $this->sendPost('auth/forgot-password', ['email' => $u->email])->assertNotFound();
        $this->sendPost('auth/reset-password', [
            'email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456',
            'password_confirmation' => 'NewSynthetic!Password456',
        ])->assertNotFound();
        $this->artisan('identity:deliver-recovery')->assertExitCode(1);
        $this->assertSame($u->password, $u->fresh()->password);
        // No destructive token drain in the pilot; a real cutover requires an approved runbook.
        $this->assertTrue(Password::tokenExists($u, $token));
    }
    public function test_scoped_recovery_transition_requires_explicit_test_opt_in(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        $this->expectException(\LogicException::class);
        app(\App\Services\ScopedRecoveryTransition::class)->invalidate('cutover');
    }

    public function test_scoped_recovery_transition_invalidates_both_stores_without_changing_identity(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true]);
        try {
            $transition = app(\App\Services\ScopedRecoveryTransition::class);
            $tokens = app(\App\Services\ScopedRecoveryTokens::class);
            foreach (['cutover', 'rollback'] as $direction) {
                $legacy = Password::createToken($u);
                $scoped = $tokens->issue($u->email, 'organization');
                $this->assertIsString($scoped);
                DB::table('recovery_requests')->insert([
                    'id' => (string) Str::ulid(), 'encrypted_email' => Crypt::encryptString($u->email),
                    'available_at' => now(), 'created_at' => now(),
                ]);
                $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
                $transition->invalidate($direction);
                $this->assertFalse(Password::tokenExists($u, $legacy));
                $this->assertFalse($tokens->isCurrent($u->email, 'organization', $scoped));
                $this->assertSame(0, DB::table('recovery_requests')->count());
                $this->assertSame(0, DB::table('scoped_recovery_requests')->count());
                $fresh = User::findOrFail($u->id);
                $this->assertSame((int) $u->security_version, (int) $fresh->security_version);
                $this->assertSame($u->mfa_secret, $fresh->mfa_secret);
                $this->assertSame($u->password, $fresh->password);
            }
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_recovery_rate_limit_handles_malformed_email_and_shares_realms(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        $this->sendPost('auth/scoped-recovery/request', ['email' => ['invalid']])->assertStatus(422);
        Cache::flush();
        $email = Str::lower(Str::random(16)).'@example.test';
        // Invalid realm fields fail validation but still consume the same limiter budget.
        $this->sendPost('auth/scoped-recovery/request', ['email' => $email, 'realm' => 'platform'])->assertStatus(422);
        $this->sendPost('platform/auth/scoped-recovery/request', ['email' => strtoupper($email), 'realm' => 'organization'])->assertStatus(422);
        $this->sendPost('auth/scoped-recovery/request', ['email' => $email])->assertStatus(429);
    }

    public function test_scoped_recovery_worker_rechecks_claim_before_delivery(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.frontend_url' => 'https://example.test']);
        try {
            DB::table('scoped_recovery_requests')->delete();
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $this->assertTrue($worker->prepareOne());
            $first = $worker->claimOne();
            $this->assertNotNull($first);
            DB::table('scoped_recovery_requests')->where('id', $first['id'])->update(['lease_until' => now()->subSecond()]);
            $second = $worker->claimOne();
            $this->assertNotNull($second);
            \Illuminate\Support\Facades\Mail::shouldReceive('mailer')->never();
            $worker->deliver($first);
            $this->assertTrue(DB::table('scoped_recovery_requests')->where('id', $second['id'])->where('lease_id', $second['lease'])->exists());
            DB::table('users')->where('id', $u->id)->increment('security_version');
            $worker->deliver($second);
            $this->assertFalse(DB::table('scoped_recovery_requests')->where('id', $second['id'])->exists());
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_platform_session_never_revives_after_role_revocation_and_restore(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $this->signIn($platform);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->getJson('/api/v1/auth/me')->assertOk();

        $roles = DB::connection('owner')->table('platform_role_assignments')->where('user_id', $platform->id);
        $roles->update(['revoked_at' => now()]);
        $roles->update(['revoked_at' => null]);
        // No request occurred while revoked. The old session must still fail.
        $this->assertSame((int) $platform->security_version + 2, (int) $platform->fresh()->security_version);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->sendPost('platform/auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJson(['mfa_required' => true]);
        $this->getJson('/platform/dashboard')->assertForbidden();
    }

    public function test_suspended_then_restored_account_never_revives_old_session(): void
    {
        $u = $this->user();
        $this->signIn($u);
        $this->getJson('/api/v1/auth/me')->assertOk();
        $users = DB::connection('owner')->table('users')->where('id', $u->id);
        $users->update(['status' => 'suspended']);
        $users->update(['status' => 'active']);
        $this->assertSame((int) $u->security_version + 2, (int) $u->fresh()->security_version);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_platform_assignment_history_cannot_be_deleted(): void
    {
        $this->setWebLoginRealm(true);
        $platform = $this->user(true);
        $roles = DB::connection('owner')->table('platform_role_assignments')->where('user_id', $platform->id);
        $roles->update(['revoked_at' => now()]);
        try {
            $roles->delete();
            $this->fail('Retired platform role history was deleted');
        } catch (QueryException $denied) {
            $this->assertSame('P0001', (string) $denied->getCode());
        }
        $this->assertTrue($roles->exists());
        $this->sendPost('auth/login', ['email' => $platform->email, 'password' => self::PASSWORD])->assertStatus(422);
    }

    public function test_identity_security_version_cannot_decrease(): void
    {
        $u = $this->user(true);
        $this->expectException(QueryException::class);
        DB::connection('owner')->table('users')->where('id', $u->id)
            ->update(['security_version' => (int) $u->security_version - 1]);
    }
    public function test_credential_changes_invalidate_old_sessions_even_after_restoration(): void
    {
        foreach (['email', 'email_verified_at', 'password', 'mfa_secret', 'mfa_confirmed_at'] as $field) {
            $u = $this->user();
            $this->signIn($u);
            $this->getJson('/api/v1/auth/me')->assertOk();
            $owner = DB::connection('owner')->table('users')->where('id', $u->id);
            $original = $owner->value($field);
            $replacement = match ($field) {
                'email' => Str::lower(Str::random(16)).'@example.test',
                'email_verified_at', 'mfa_confirmed_at' => null,
                'password' => Hash::make('Replacement!Synthetic456'),
                'mfa_secret' => Crypt::encryptString((new Google2FA)->generateSecretKey(32)),
            };
            $owner->update([$field => $replacement]);
            $owner->update([$field => $original]);
            $this->assertSame((int) $u->security_version + 2, (int) $u->fresh()->security_version);
            $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        }
    }

    public function test_mfa_confirmation_rejects_replaced_pending_enrollment(): void
    {
        $u = $this->user();
        $u->mfa_confirmed_at = null;
        $u->mfa_secret = null;
        $u->save();
        $u->refresh();
        $this->signIn($u, false);
        $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertOk();
        $firstBinding = session()->get('mfa_enrollment_binding');
        $secondSecret = $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertOk()->json('secret');
        $secondBinding = session()->get('mfa_enrollment_binding');
        $this->assertNotSame($firstBinding, $secondBinding);
        $this->withSession(['mfa_enrollment_binding' => $firstBinding]);
        $code = (new Google2FA)->getCurrentOtp($secondSecret);
        $this->sendPost('auth/mfa/confirm', ['code' => $code])->assertForbidden();
        $this->assertNull($u->fresh()->mfa_confirmed_at);
        $this->withSession(['mfa_enrollment_binding' => $secondBinding]);
        $this->sendPost('auth/mfa/confirm', ['code' => $code])->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJson(['mfa_verified' => true]);
    }

    public function test_password_rehash_captures_current_security_version(): void
    {
        $u = $this->user();
        DB::connection('owner')->table('users')->where('id', $u->id)
            ->update(['password' => Hash::make(self::PASSWORD, ['time' => 2])]);
        $before = (int) $u->fresh()->security_version;
        $this->sendPost('auth/login', ['email' => $u->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertSame($before + 1, (int) $u->fresh()->security_version);
        $this->assertSame($before + 1, session()->get('security_version'));
        $this->getJson('/api/v1/auth/me')->assertOk();
    }
    public function test_runtime_user_column_permissions_are_narrow(): void
    {
        foreach (['id', 'email', 'email_verified_at', 'status', 'recovery_generation', 'created_at'] as $column) {
            $this->assertFalse((bool) DB::selectOne("SELECT has_column_privilege(current_user, 'users', ?, 'UPDATE') AS allowed", [$column])->allowed, $column);
        }
        foreach (['status', 'security_version', 'recovery_generation', 'mfa_secret', 'mfa_pending_secret', 'mfa_confirmed_at', 'mfa_last_step', 'recovery_codes', 'remember_token'] as $column) {
            $this->assertFalse((bool) DB::selectOne("SELECT has_column_privilege(current_user, 'users', ?, 'INSERT') AS allowed", [$column])->allowed, $column);
        }
        foreach (['password', 'remember_token', 'mfa_secret', 'mfa_pending_secret', 'mfa_confirmed_at', 'mfa_last_step', 'recovery_codes', 'security_version', 'updated_at'] as $column) {
            $this->assertTrue((bool) DB::selectOne("SELECT has_column_privilege(current_user, 'users', ?, 'UPDATE') AS allowed", [$column])->allowed, $column);
        }
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'users', 'UPDATE') AS allowed")->allowed);
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'users', 'INSERT') AS allowed")->allowed);
    }

    public function test_runtime_cannot_write_administrative_identity_columns(): void
    {
        $u = $this->user();
        foreach (['status' => 'suspended', 'email' => 'blocked@example.test', 'email_verified_at' => null, 'recovery_generation' => 99] as $column => $value) {
            try {
                DB::table('users')->where('id', $u->id)->update([$column => $value]);
                $this->fail('Runtime wrote protected identity column: '.$column);
            } catch (QueryException $denied) {
                $this->assertSame('42501', (string) $denied->getCode());
            }
        }
        $this->assertSame('active', $u->fresh()->status);
        $this->assertSame($u->email, $u->fresh()->email);
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->assertSame((int) $u->recovery_generation, (int) $u->fresh()->recovery_generation);
    }

    public function test_runtime_has_no_scoped_recovery_table_permissions(): void
    {
        foreach (['scoped_recovery_requests', 'scoped_recovery_tokens'] as $table) {
            foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'] as $privilege) {
                $this->assertFalse((bool) DB::selectOne('SELECT has_table_privilege(current_user, ?, ?) AS allowed', [$table, $privilege])->allowed, $table.':'.$privilege);
            }
        }
    }
    public function test_runtime_database_boundary_accepts_restricted_role_and_rejects_owner(): void
    {
        $boundary = app(\App\Security\RuntimeDatabaseBoundary::class);
        $this->assertTrue($boundary->allows());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_runtime_database_boundary_rejects_effective_column_grants(): void
    {
        $owner = DB::connection('owner');
        $boundary = app(\App\Security\RuntimeDatabaseBoundary::class);
        $this->assertTrue($boundary->allows());
        // Committed grants on disposable CI schema; always restore in finally.
        $owner->statement('GRANT UPDATE (status) ON public.users TO li_app');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('REVOKE UPDATE (status) ON public.users FROM li_app');
        }
        $owner->statement('GRANT SELECT (encrypted_payload) ON public.scoped_recovery_requests TO li_app');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('REVOKE SELECT (encrypted_payload) ON public.scoped_recovery_requests FROM li_app');
        }
        $this->assertTrue($boundary->allows());
    }

    public function test_runtime_database_boundary_rejects_role_membership_and_unforced_rls(): void
    {
        $owner = DB::connection('owner');
        $boundary = app(\App\Security\RuntimeDatabaseBoundary::class);
        $this->assertTrue($boundary->allows());
        $owner->statement('GRANT pg_read_all_data TO li_app');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('REVOKE pg_read_all_data FROM li_app');
        }
        $owner->statement('ALTER TABLE public.organizations NO FORCE ROW LEVEL SECURITY');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('ALTER TABLE public.organizations FORCE ROW LEVEL SECURITY');
        }
        $this->assertTrue($boundary->allows());
    }
    public function test_synthetic_recovery_role_contract_separates_intake_worker_and_redeem(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $sql = file_get_contents(__DIR__.'/../Support/scoped_recovery_role_fixture.sql');
        $this->assertIsString($sql);
        $owner->beginTransaction();
        try {
            $owner->unprepared($sql);
            $roles = ['li_test_recovery_intake', 'li_test_recovery_worker', 'li_test_recovery_redeem'];
            foreach ($roles as $role) {
                $attributes = $owner->selectOne('SELECT rolcanlogin, rolsuper, rolbypassrls, rolcreaterole, rolcreatedb, rolreplication FROM pg_roles WHERE rolname = ?', [$role]);
                foreach ((array) $attributes as $value) {
                    $this->assertFalse((bool) $value);
                }
                $this->assertFalse((bool) $owner->selectOne("SELECT pg_has_role('li_app', ?, 'MEMBER') AS allowed", [$role])->allowed);
                $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.platform_role_assignments', 'INSERT,UPDATE') AS allowed", [$role])->allowed);
                $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.audit_events', 'SELECT,UPDATE') AS allowed", [$role])->allowed);
                $this->assertFalse((bool) $owner->selectOne("SELECT has_table_privilege(?, 'public.audit_events', 'DELETE,TRUNCATE') AS allowed", [$role])->allowed);
                $this->assertFalse((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.users', 'status', 'UPDATE') AS allowed", [$role])->allowed);
            }

            $intake = $roles[0];
            $worker = $roles[1];
            $redeem = $roles[2];
            $this->assertTrue((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.scoped_recovery_requests', 'encrypted_payload', 'INSERT') AS allowed", [$intake])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.scoped_recovery_requests', 'phase', 'INSERT') AS allowed", [$intake])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.scoped_recovery_requests', 'SELECT,UPDATE') AS allowed", [$intake])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.users', 'SELECT,UPDATE,INSERT') AS allowed", [$intake])->allowed);
            $this->assertTrue((bool) $owner->selectOne("SELECT has_table_privilege(?, 'public.scoped_recovery_tokens', 'INSERT') AS allowed", [$worker])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.users', 'UPDATE') AS allowed", [$worker])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.users', 'password', 'SELECT') AS allowed", [$worker])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.scoped_recovery_requests', 'INSERT') AS allowed", [$worker])->allowed);
            $this->assertTrue((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.users', 'password', 'UPDATE') AS allowed", [$redeem])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_column_privilege(?, 'public.users', 'mfa_secret', 'UPDATE') AS allowed", [$redeem])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.scoped_recovery_tokens', 'INSERT,UPDATE') AS allowed", [$redeem])->allowed);
            $this->assertFalse((bool) $owner->selectOne("SELECT has_any_column_privilege(?, 'public.scoped_recovery_requests', 'SELECT,INSERT,UPDATE') AS allowed", [$redeem])->allowed);

            // Demonstrate real append-only intake DML under the fixture role.
            // SET ROLE is confined to this rollback-only test, never HTTP code.
            $id = (string) Str::ulid();
            $owner->statement('SET LOCAL ROLE li_test_recovery_intake');
            $owner->table('public.scoped_recovery_requests')->insert([
                'id' => $id,
                'encrypted_payload' => Crypt::encryptString('synthetic fixture only'),
                'created_at' => now(),
                'expires_at' => now()->addMinutes(15),
            ]);
            $owner->statement('RESET ROLE');
            $this->assertSame('queued', $owner->table('public.scoped_recovery_requests')->where('id', $id)->value('phase'));
        } finally {
            $owner->rollBack();
        }
    }
    public function test_platform_role_rehearsal_requires_explicit_opt_in(): void
    {
        $actor = $this->user(true);
        $target = $this->user(true);
        $this->expectException(\LogicException::class);
        app(\App\Security\PlatformRoleLifecycle::class)->setRevoked($actor, $target->id, true);
    }

    public function test_platform_role_lifecycle_is_audited_idempotent_and_invalidates_versions(): void
    {
        config(['foundation.platform_role_lifecycle_test_enabled' => true]);
        $actor = $this->user(true);
        $target = $this->user(true);
        $service = app(\App\Security\PlatformRoleLifecycle::class);
        $this->assertTrue($service->setRevoked($actor, $target->id, true));
        $this->assertFalse($service->setRevoked($actor, $target->id, true));
        $this->assertSame((int) $target->security_version + 1, (int) $target->fresh()->security_version);
        $this->assertTrue($service->setRevoked($actor, $target->id, false));
        $this->assertFalse($service->setRevoked($actor, $target->id, false));
        $this->assertSame((int) $target->security_version + 2, (int) $target->fresh()->security_version);
        $events = DB::connection('owner')->table('audit_events')->where('actor_id', $actor->id)->where('target_id', $target->id);
        $this->assertSame(1, (clone $events)->where('event', 'platform.role_revoked')->count());
        $this->assertSame(1, (clone $events)->where('event', 'platform.role_restored')->count());
    }

    public function test_platform_role_lifecycle_rejects_self_tenant_promotion_and_stale_actor(): void
    {
        config(['foundation.platform_role_lifecycle_test_enabled' => true]);
        $actor = $this->user(true);
        $target = $this->user(true);
        $tenant = $this->user();
        $service = app(\App\Security\PlatformRoleLifecycle::class);
        foreach ([[$actor, $actor->id, true], [$actor, $tenant->id, false], [$tenant, $target->id, true]] as [$operator, $id, $revoke]) {
            try {
                $service->setRevoked($operator, $id, $revoke);
                $this->fail('Unauthorized role change accepted');
            } catch (\DomainException $denied) {
                $this->assertNotEmpty($denied->getMessage());
            }
        }
        DB::connection('owner')->table('users')->where('id', $actor->id)->increment('security_version');
        $this->expectException(\DomainException::class);
        $service->setRevoked($actor, $target->id, true);
    }

    public function test_platform_role_lifecycle_rolls_back_when_audit_insert_fails(): void
    {
        config(['foundation.platform_role_lifecycle_test_enabled' => true]);
        $actor = $this->user(true);
        $target = $this->user(true);
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $owner->beginTransaction();
        try {
            $owner->statement("ALTER TABLE public.audit_events ADD CONSTRAINT synthetic_role_audit_failure CHECK (event <> 'platform.role_revoked') NOT VALID");
            try {
                app(\App\Security\PlatformRoleLifecycle::class)->setRevoked($actor, $target->id, true);
                $this->fail('Role change survived failed audit');
            } catch (QueryException $denied) {
                $this->assertSame('23514', (string) $denied->getCode());
            }
            $this->assertNull($owner->table('platform_role_assignments')->where('user_id', $target->id)->value('revoked_at'));
            $this->assertSame((int) $target->security_version, (int) $owner->table('users')->where('id', $target->id)->value('security_version'));
        } finally {
            $owner->rollBack();
        }
    }

    public function test_bootstrap_cannot_restart_after_all_platform_roles_are_revoked(): void
    {
        $this->user(true);
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $owner->beginTransaction();
        try {
            // Synthetic database only; roll back every change including trigger effects.
            $owner->table('platform_role_assignments')->where('role_key', 'super_admin')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->artisan('identity:bootstrap', ['email' => 'synthetic-bootstrap-denied@example.test'])
                ->expectsOutput('Bootstrap already completed; use the reviewed recovery process.')
                ->assertExitCode(1);
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_worker_skips_invalid_ready_row_and_fences_expired_acknowledgement(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        try {
            $this->assertSame('li_test', DB::connection()->getDatabaseName());
            DB::table('scoped_recovery_requests')->delete();
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $bad = (string) Str::ulid();
            DB::table('scoped_recovery_requests')->insert([
                'id' => $bad, 'phase' => 'ready', 'encrypted_payload' => 'invalid-ciphertext',
                'created_at' => now()->subMinutes(2), 'available_at' => now()->subMinute(),
                'expires_at' => now()->addMinutes(10),
            ]);
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $this->assertTrue($worker->prepareOne());
            $claim = $worker->claimOne();
            $this->assertNotNull($claim);
            $this->assertSame($u->email, $claim['email']);
            $this->assertFalse(DB::table('scoped_recovery_requests')->where('id', $bad)->exists());
            DB::table('scoped_recovery_requests')->where('id', $claim['id'])->update(['lease_until' => now()->subSecond()]);
            $worker->finish($claim['id'], $claim['lease'], true);
            $this->assertTrue(DB::table('scoped_recovery_requests')->where('id', $claim['id'])->exists());
            $new = $worker->claimOne();
            $this->assertNotNull($new);
            $this->assertSame($claim['token'], $new['token']);
            $this->assertNotSame($claim['lease'], $new['lease']);
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_cleanup_is_bounded_and_preserves_current_tokens(): void
    {
        $users = [$this->user(), $this->user(), $this->user()];
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $this->assertSame('li_test', DB::connection()->getDatabaseName());
            $owner = DB::connection();
            $owner->beginTransaction();
            try {
                // Isolate expiry ordering without retaining fixture changes.
                DB::table('scoped_recovery_tokens')->delete();
                $service = app(\App\Services\ScopedRecoveryTokens::class);
                foreach ($users as $u) {
                    $this->assertIsString($service->issue($u->email, 'organization'));
                }
                foreach (array_slice($users, 0, 2) as $i => $u) {
                    DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->update([
                        'issued_at' => now()->subMinutes(40 - $i), 'expires_at' => now()->subMinutes(10 - $i),
                    ]);
                }
                $this->assertSame(1, $service->cleanupExpired(1));
                $this->assertFalse(DB::table('scoped_recovery_tokens')->where('user_id', $users[0]->id)->exists());
                $this->assertTrue(DB::table('scoped_recovery_tokens')->where('user_id', $users[1]->id)->exists());
                $this->assertSame(1, $service->cleanupExpired(100));
                $this->assertTrue(DB::table('scoped_recovery_tokens')->where('user_id', $users[2]->id)->exists());
            } finally {
                $owner->rollBack();
            }
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_scoped_recovery_issue_rejects_expired_request_deadline(): void
    {
        $u = $this->user();
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        try {
            $service = app(\App\Services\ScopedRecoveryTokens::class);
            $this->assertNull($service->issue($u->email, 'organization', now()->subSecond()));
            $this->assertFalse(DB::table('scoped_recovery_tokens')->where('user_id', $u->id)->exists());
            $this->assertIsString($service->issue($u->email, 'organization', now()->addMinute()));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_recovery_workers_skip_locked_rows_and_recover_rolled_back_preparation(): void
    {
        $first = $this->user();
        $second = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        $this->setWebLoginRealm(true);
        config([
            'database.connections.recovery_peer' => config('database.connections.owner'),
            'foundation.scoped_recovery_test_enabled' => true,
        ]);
        $peer = DB::connection('recovery_peer');
        $ids = [(string) Str::ulid(), (string) Str::ulid()];
        try {
            $this->assertNotSame(
                $owner->selectOne('SELECT pg_backend_pid() AS pid')->pid,
                $peer->selectOne('SELECT pg_backend_pid() AS pid')->pid,
            );
            $owner->statement("SET statement_timeout = '5s'");
            $peer->statement("SET statement_timeout = '5s'");
            $peer->statement("SET lock_timeout = '2s'");
            foreach ([$first, $second] as $i => $user) {
                $owner->table('scoped_recovery_requests')->insert([
                    'id' => $ids[$i], 'encrypted_payload' => Crypt::encryptString(json_encode([
                        'email' => $user->email, 'realm' => 'organization',
                    ], JSON_THROW_ON_ERROR)), 'created_at' => now()->subMinute(),
                    'available_at' => now()->subMinute(), 'expires_at' => now()->addMinutes(15),
                ]);
            }
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $owner->beginTransaction();
            // Isolate fixtures without deleting other requests. Lock all existing
            // queue rows except the second; the peer must skip the held rows.
            $owner->table('scoped_recovery_requests')->where('id', '<>', $ids[1])->lockForUpdate()->get(['id']);
            DB::setDefaultConnection('owner');
            // Prevent the first worker from choosing other existing locked rows:
            // temporarily defer those rows in its own uncommitted transaction.
            $owner->table('scoped_recovery_requests')->whereNotIn('id', $ids)->update(['available_at' => now()->addHour()]);
            $owner->table('scoped_recovery_requests')->where('id', $ids[0])->update(['available_at' => now()->subMinutes(2)]);
            $this->assertTrue($worker->prepareOne());
            $this->assertSame('ready', $owner->table('scoped_recovery_requests')->where('id', $ids[0])->value('phase'));

            DB::setDefaultConnection('recovery_peer');
            $this->assertTrue($worker->prepareOne());
            $this->assertSame('ready', $peer->table('scoped_recovery_requests')->where('id', $ids[1])->value('phase'));
            $claim = $worker->claimOne();
            $this->assertNotNull($claim);
            $this->assertSame($ids[1], $claim['id']);
            $this->assertNull($worker->claimOne());

            // Simulated process loss before commit: PostgreSQL discards both
            // the ready transition and token/audit insert in that transaction.
            $owner->rollBack();
            $this->assertSame('queued', $peer->table('scoped_recovery_requests')->where('id', $ids[0])->value('phase'));
            $this->assertFalse($peer->table('scoped_recovery_tokens')->where('user_id', $first->id)->exists());
            $this->assertFalse($peer->table('audit_events')->where('actor_id', $first->id)
                ->where('event', 'identity.scoped_recovery_issued')->exists());

            $owner->beginTransaction();
            $owner->table('scoped_recovery_requests')->where('id', '<>', $ids[0])->lockForUpdate()->get(['id']);
            $this->assertTrue($worker->prepareOne());
            $recovered = $worker->claimOne();
            $this->assertNotNull($recovered);
            $this->assertSame($ids[0], $recovered['id']);
            $this->assertNull($worker->claimOne());
            $owner->rollBack();
            $this->assertSame(1, $peer->table('audit_events')->where('actor_id', $first->id)
                ->where('event', 'identity.scoped_recovery_issued')->count());
        } finally {
            if ($owner->transactionLevel() > 0) {
                $owner->rollBack();
            }
            $owner->table('scoped_recovery_requests')->whereIn('id', $ids)->delete();
            $owner->table('scoped_recovery_tokens')->whereIn('user_id', [$first->id, $second->id])->delete();
            $owner->statement('RESET statement_timeout');
            DB::setDefaultConnection($previous);
            DB::purge('recovery_peer');
        }
    }

    public function test_scoped_recovery_mail_failure_retries_same_token_and_stops_at_five_attempts(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config([
            'foundation.scoped_recovery_test_enabled' => true,
            'foundation.frontend_url' => 'https://example.test',
        ]);
        $owner->beginTransaction();
        try {
            // Deferred unrelated rows and fixture writes are always rolled back.
            $owner->table('scoped_recovery_requests')->update(['available_at' => now()->addHour()]);
            $id = (string) Str::ulid();
            $owner->table('scoped_recovery_requests')->insert([
                'id' => $id, 'encrypted_payload' => Crypt::encryptString(json_encode([
                    'email' => $u->email, 'realm' => 'organization',
                ], JSON_THROW_ON_ERROR)), 'created_at' => now(), 'available_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ]);
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $this->assertTrue($worker->prepareOne());
            $mailer = \Mockery::mock(\Illuminate\Mail\Mailer::class);
            $mailer->shouldReceive('raw')->times(5)->andThrow(new \RuntimeException('Synthetic transport failure'));
            \Illuminate\Support\Facades\Mail::shouldReceive('mailer')->with('array')->times(5)->andReturn($mailer);
            $token = null;
            $leases = [];
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $claim = $worker->claimOne();
                $this->assertNotNull($claim);
                $this->assertSame($id, $claim['id']);
                $token ??= $claim['token'];
                $this->assertSame($token, $claim['token']);
                $this->assertNotContains($claim['lease'], $leases);
                $leases[] = $claim['lease'];
                $worker->deliver($claim);
                $row = $owner->table('scoped_recovery_requests')->where('id', $id)->first();
                if ($attempt < 5) {
                    $this->assertNotNull($row);
                    $this->assertSame($attempt, (int) $row->attempts);
                    $this->assertNull($row->lease_id);
                    $this->assertNull($worker->claimOne(), 'Retry must wait for availability.');
                    $owner->table('scoped_recovery_requests')->where('id', $id)->update(['available_at' => now()->subSecond()]);
                } else {
                    $this->assertNull($row);
                }
            }
            $this->assertNull($worker->claimOne());
            $this->assertSame(1, $owner->table('audit_events')->where('actor_id', $u->id)
                ->where('event', 'identity.scoped_recovery_issued')->count());
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_recovery_mode_state_is_private_to_trusted_database_roles(): void
    {
        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'] as $privilege) {
            $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege(current_user, 'public.recovery_mode_state', ?) AS allowed", [$privilege])->allowed);
        }
        $this->assertFalse((bool) DB::selectOne("SELECT has_any_column_privilege(current_user, 'public.recovery_mode_state', 'SELECT,INSERT,UPDATE') AS allowed")->allowed);
    }

    public function test_recovery_mode_fence_requires_explicit_opt_in(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true]);
        $this->expectException(\LogicException::class);
        app(\App\Services\RecoveryModeFence::class)->run('legacy', 1, fn () => true);
    }

    public function test_recovery_mode_fence_rejects_stale_epoch_after_cutover_and_rollback(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true, 'foundation.recovery_mode_fence_test_enabled' => true]);
        $owner->beginTransaction();
        try {
            $fence = app(\App\Services\RecoveryModeFence::class);
            $state = $owner->table('recovery_mode_state')->where('id', 1)->first();
            $this->assertSame('legacy', $state->mode);
            $epoch = (int) $state->epoch;
            $this->assertTrue($fence->run('legacy', $epoch, fn () => true));
            $this->assertSame($epoch + 1, $fence->switchMode('legacy', $epoch));
            config(['foundation.recovery_mode_expected_epoch' => $epoch + 1]);
            $token = $fence->run('scoped', $epoch + 1, fn () => app(\App\Services\ScopedRecoveryTokens::class)->issue($u->email, 'organization'));
            $this->assertIsString($token);
            $this->assertSame($epoch + 2, $fence->switchMode('scoped', $epoch + 1));
            $this->assertFalse($owner->table('scoped_recovery_tokens')->where('user_id', $u->id)->exists());
            foreach ([['legacy', $epoch], ['scoped', $epoch + 1]] as [$mode, $oldEpoch]) {
                $called = false;
                try {
                    $fence->run($mode, $oldEpoch, function () use (&$called): void {
                        $called = true;
                    });
                    $this->fail('Stale mode snapshot accepted.');
                } catch (\LogicException $denied) {
                    $this->assertFalse($called);
                }
            }
            try {
                $fence->switchMode('legacy', $epoch);
                $this->fail('Stale transition accepted.');
            } catch (\LogicException $denied) {
                $this->assertSame('Stale recovery mode snapshot.', $denied->getMessage());
            }
            $this->assertTrue($fence->run('legacy', $epoch + 2, fn () => true));
            $this->assertSame((int) $u->security_version, (int) $u->fresh()->security_version);
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_scoped_http_and_worker_reject_stale_process_epoch(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true, 'foundation.recovery_mode_fence_test_enabled' => true]);
        $owner->beginTransaction();
        try {
            $fence = app(\App\Services\RecoveryModeFence::class);
            $state = $owner->table('recovery_mode_state')->where('id', 1)->first();
            $this->assertSame('legacy', $state->mode);
            $epoch = $fence->switchMode('legacy', (int) $state->epoch);
            config(['foundation.recovery_mode_expected_epoch' => $epoch]);
            $this->sendPost('auth/scoped-recovery/request', ['email' => $u->email])->assertStatus(202);
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            $this->assertTrue($worker->prepareOne());
            $claim = $worker->claimOne();
            $this->assertNotNull($claim);
            $this->assertSame($u->email, $claim['email']);
            $legacyEpoch = $fence->switchMode('scoped', $epoch);
            $newEpoch = $fence->switchMode('legacy', $legacyEpoch);
            // Old process still holds the earlier scoped generation, even
            // though the authoritative mode is scoped again.
            $this->sendPost('auth/scoped-recovery/request', ['email' => Str::lower(Str::random(16)).'@example.test'])->assertStatus(503);
            // Preserve the shared two-per-account recovery limit: the original
            // account has one intake and this redemption attempt.
            $this->sendPost('auth/scoped-recovery/reset', [
                'email' => $u->email, 'token' => $claim['token'], 'password' => 'NewSynthetic!Password456',
                'password_confirmation' => 'NewSynthetic!Password456',
            ])->assertStatus(503);
            \Illuminate\Support\Facades\Mail::shouldReceive('mailer')->never();
            try {
                $worker->deliver($claim);
                $this->fail('Stale worker was allowed to dispatch.');
            } catch (\App\Services\RecoveryModeMismatch $denied) {
                $this->assertSame('Stale recovery mode snapshot.', $denied->getMessage());
            }
            $this->assertSame(0, $owner->table('scoped_recovery_requests')->count());
            $this->assertSame($u->password, $u->fresh()->password);
            config(['foundation.recovery_mode_expected_epoch' => $newEpoch]);
            $this->sendPost('auth/scoped-recovery/request', ['email' => Str::lower(Str::random(16)).'@example.test'])->assertStatus(202);
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }

    public function test_fenced_recovery_requires_explicit_epoch_and_blocks_legacy_fallback(): void
    {
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true, 'foundation.recovery_mode_fence_test_enabled' => true]);
        $this->sendPost('auth/scoped-recovery/request', ['email' => 'synthetic@example.test'])->assertStatus(503);
        config(['foundation.scoped_recovery_test_enabled' => false]);
        $this->sendPost('auth/forgot-password', ['email' => 'legacy@example.test'])->assertNotFound();
        $this->artisan('identity:deliver-recovery')->assertExitCode(1);
    }
    public function test_legacy_recovery_token_is_bound_to_identity_and_rejects_restored_account(): void
    {
        $u = $this->user(true);
        $token = Password::createToken($u);
        $row = DB::table('password_reset_tokens')->where('email', $u->email)->first();
        $this->assertSame($u->id, $row->user_id);
        $this->assertSame((int) $u->security_version, (int) $row->security_version);
        $this->assertSame((int) $u->recovery_generation, (int) $row->recovery_generation);
        $owner = DB::connection('owner');
        $roles = $owner->table('platform_role_assignments')->where('user_id', $u->id);
        $roles->update(['revoked_at' => now()]);
        $roles->update(['revoked_at' => null]);
        $data = ['email' => $u->email, 'token' => $token, 'password' => 'NewSynthetic!Password456',
            'password_confirmation' => 'NewSynthetic!Password456'];
        // The legacy broker hash still matches, but the HTTP identity binding does not.
        $this->assertTrue(Password::tokenExists($u, $token));
        $this->sendPost('auth/reset-password', $data)->assertStatus(422);
        $this->assertSame($u->password, $u->fresh()->password);
        $data['token'] = Password::createToken($u->fresh());
        $this->sendPost('auth/reset-password', $data)->assertNoContent();
        $this->assertSame($u->mfa_secret, $u->fresh()->mfa_secret);
    }

    public function test_legacy_recovery_token_rejects_email_change_then_restoration(): void
    {
        $u = $this->user();
        $token = Password::createToken($u);
        $owner = DB::connection('owner')->table('users')->where('id', $u->id);
        $owner->update(['email' => Str::lower(Str::random(16)).'@example.test']);
        $owner->update(['email' => $u->email]);
        $this->sendPost('auth/reset-password', ['email' => $u->email, 'token' => $token,
            'password' => 'NewSynthetic!Password456', 'password_confirmation' => 'NewSynthetic!Password456'])->assertStatus(422);
        $this->assertSame($u->password, $u->fresh()->password);
    }

    public function test_legacy_recovery_runtime_cannot_rewrite_binding_or_expiry(): void
    {
        $u = $this->user();
        Password::createToken($u);
        foreach (['user_id', 'security_version', 'recovery_generation', 'created_at', 'token'] as $column) {
            $this->assertFalse((bool) DB::selectOne("SELECT has_column_privilege(current_user, 'public.password_reset_tokens', ?, 'UPDATE') AS allowed", [$column])->allowed);
        }
        try {
            DB::table('password_reset_tokens')->where('email', $u->email)->update(['email' => $u->email]);
            $this->fail('Legacy token update was accepted.');
        } catch (QueryException $denied) {
            $this->assertSame('P0001', (string) $denied->getCode());
        }
        $this->assertTrue(DB::table('password_reset_tokens')->where('email', $u->email)->exists());
    }
    public function test_recovery_transition_times_out_while_other_connection_holds_shared_mode_lock(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        $this->setWebLoginRealm(true);
        config(['database.connections.transition_peer' => config('database.connections.owner'),
             'foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true, 'foundation.recovery_mode_fence_test_enabled' => true]);
        $peer = DB::connection('transition_peer');
        try {
            $this->assertNotSame($owner->selectOne('SELECT pg_backend_pid() AS pid')->pid,
                $peer->selectOne('SELECT pg_backend_pid() AS pid')->pid);
            $owner->beginTransaction();
            $state = $owner->table('recovery_mode_state')->where('id', 1)->sharedLock()->first();
            $this->assertNotNull($state);
            DB::setDefaultConnection('transition_peer');
            try {
                app(\App\Services\RecoveryModeFence::class)->switchMode($state->mode, (int) $state->epoch);
                $this->fail('Transition acquired exclusive lock despite held shared lock.');
            } catch (QueryException $denied) {
                $this->assertSame('55P03', (string) $denied->getCode());
            }
            $this->assertSame(0, $peer->transactionLevel());
            $this->assertSame($state->mode, $peer->table('recovery_mode_state')->where('id', 1)->value('mode'));
            $this->assertSame((int) $state->epoch, (int) $peer->table('recovery_mode_state')->where('id', 1)->value('epoch'));
        } finally {
            if ($owner->transactionLevel() > 0) {
                $owner->rollBack();
            }
            DB::setDefaultConnection($previous);
            DB::purge('transition_peer');
        }
    }

    public function test_recovery_transition_audit_failure_rolls_back_both_stores_and_epoch(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true,
            'foundation.scoped_recovery_transition_test_enabled' => true]);
        $owner->beginTransaction();
        try {
            $state = $owner->table('recovery_mode_state')->where('id', 1)->first();
            $this->assertSame('legacy', $state->mode);
            $legacy = Password::createToken($u);
            $scoped = app(\App\Services\ScopedRecoveryTokens::class)->issue($u->email, 'organization');
            $this->assertIsString($scoped);
            $legacyRequest = (string) Str::ulid();
            $scopedRequest = (string) Str::ulid();
            $owner->table('recovery_requests')->insert(['id' => $legacyRequest,
                'encrypted_email' => Crypt::encryptString($u->email), 'created_at' => now(), 'available_at' => now()]);
            $owner->table('scoped_recovery_requests')->insert(['id' => $scopedRequest,
                'encrypted_payload' => Crypt::encryptString(json_encode(['email' => $u->email, 'realm' => 'organization'], JSON_THROW_ON_ERROR)),
                'created_at' => now(), 'expires_at' => now()->addMinutes(30)]);
            $owner->statement("ALTER TABLE public.audit_events ADD CONSTRAINT synthetic_transition_audit_failure CHECK (event <> 'identity.recovery_test_cutover') NOT VALID");
            config(['foundation.recovery_mode_fence_test_enabled' => true]);
            try {
                app(\App\Services\RecoveryModeFence::class)->switchMode('legacy', (int) $state->epoch);
                $this->fail('Transition survived failed audit.');
            } catch (QueryException $denied) {
                $this->assertSame('23514', (string) $denied->getCode());
            }
            $this->assertSame('legacy', $owner->table('recovery_mode_state')->where('id', 1)->value('mode'));
            $this->assertSame((int) $state->epoch, (int) $owner->table('recovery_mode_state')->where('id', 1)->value('epoch'));
            $this->assertTrue(Password::tokenExists($u, $legacy));
            $this->assertTrue($owner->table('scoped_recovery_tokens')->where('user_id', $u->id)->exists());
            $this->assertTrue($owner->table('recovery_requests')->where('id', $legacyRequest)->exists());
            $this->assertTrue($owner->table('scoped_recovery_requests')->where('id', $scopedRequest)->exists());
            $this->assertSame((int) $u->security_version, (int) $u->fresh()->security_version);
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_legacy_queue_rejects_stale_identity_and_old_email_only_payload(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $owner->beginTransaction();
        try {
            $owner->table('recovery_requests')->delete();
            $queue = app(\App\Services\LegacyRecoveryQueue::class);
            $queue->enqueue($u->email);
            $owner->table('users')->where('id', $u->id)->update(['status' => 'suspended']);
            $owner->table('users')->where('id', $u->id)->update(['status' => 'active']);
            $owner->table('recovery_requests')->insert(['id' => (string) Str::ulid(),
                'encrypted_email' => Crypt::encryptString($u->email), 'created_at' => now(), 'available_at' => now()]);
            $this->assertTrue($queue->prepareOne());
            $this->assertTrue($queue->prepareOne());
            $this->assertFalse($queue->prepareOne());
            $this->assertNull($queue->claimOne());
            $this->assertFalse($owner->table('password_reset_tokens')->where('email', $u->email)->exists());
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }

    public function test_legacy_queue_retries_durable_token_and_rejects_stale_acknowledgement(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $owner->beginTransaction();
        try {
            $owner->table('recovery_requests')->delete();
            $queue = app(\App\Services\LegacyRecoveryQueue::class);
            $queue->enqueue($u->email);
            $this->assertTrue($queue->prepareOne());
            $claim = $queue->claimOne();
            $this->assertNotNull($claim);
            $this->assertNull($queue->claimOne());
            $row = $owner->table('recovery_requests')->where('id', $claim['id']);
            // Read on a clone: value() sets a limit and a subsequent PostgreSQL update can select ctid.
            $cipher = (clone $row)->value('encrypted_email');
            $hash = $owner->table('password_reset_tokens')->where('email', $u->email)->value('token');
            $queue->finish($claim, false);
            $this->assertNull($queue->claimOne());
            $row->update(['available_at' => now()->subSecond()]);
            $second = $queue->claimOne();
            $this->assertNotNull($second);
            $this->assertNotSame($claim['lease'], $second['lease']);
            $queue->finish($claim, true);
            $this->assertSame($cipher, $row->value('encrypted_email'));
            $this->assertSame($hash, $owner->table('password_reset_tokens')->where('email', $u->email)->value('token'));
            \Illuminate\Support\Facades\Notification::fake();
            $queue->deliver($second);
            \Illuminate\Support\Facades\Notification::assertSentTo($u, \Illuminate\Auth\Notifications\ResetPassword::class);
            $this->assertFalse($row->exists());
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }

    public function test_legacy_queue_cleanup_rejects_expired_request_and_preserves_current_request(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $owner->beginTransaction();
        try {
            $owner->table('recovery_requests')->delete();
            $queue = app(\App\Services\LegacyRecoveryQueue::class);
            $queue->enqueue($u->email);
            $old = $owner->table('recovery_requests')->value('id');
            $owner->table('recovery_requests')->where('id', $old)->update(['created_at' => now()->subMinutes(31)]);
            $queue->enqueue($u->email);
            $queue->cleanup(1);
            $this->assertFalse($owner->table('recovery_requests')->where('id', $old)->exists());
            $this->assertSame(1, $owner->table('recovery_requests')->count());
            $this->assertTrue($queue->prepareOne());
            $this->assertNotNull($queue->claimOne());
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_password_only_platform_session_cannot_replace_confirmed_mfa(): void
    {
        $this->setWebLoginRealm(true);
        $u = $this->user(true);
        $original = $u->mfa_secret;
        $this->sendPost('platform/auth/login', ['email' => $u->email, 'password' => self::PASSWORD])->assertOk();
        $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertStatus(409);
        $this->getJson('/platform/dashboard')->assertForbidden();
        $this->assertSame($original, $u->fresh()->mfa_secret);
        $this->assertNotNull($u->fresh()->mfa_confirmed_at);
    }

    public function test_partial_confirmed_factor_cannot_be_overwritten_by_password_only_enrollment(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $owner->table('users')->where('id', $u->id)->update(['mfa_confirmed_at' => null]);
        $fresh = $u->fresh();
        $this->assertNotNull($fresh->mfa_secret);
        $this->signIn($fresh, false);
        $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertStatus(409);
        $this->assertSame($u->mfa_secret, $u->fresh()->mfa_secret);
    }

    public function test_missing_confirmed_factor_secret_denies_privileged_access_even_with_session_assurance(): void
    {
        $this->setWebLoginRealm(true);
        $u = $this->user(true);
        DB::connection('owner')->table('users')->where('id', $u->id)->update(['mfa_secret' => null]);
        $fresh = $u->fresh();
        $this->assertNotNull($fresh->mfa_confirmed_at);
        $this->signIn($fresh);
        $this->withSession(['web_login_realm' => 'platform']);
        $this->getJson('/platform/dashboard')->assertForbidden();
        $this->sendPost('auth/mfa/enroll', ['password' => self::PASSWORD])->assertStatus(409);
    }
    public function test_mfa_recovery_case_storage_is_private_to_trusted_roles(): void
    {
        foreach (['mfa_recovery_cases', 'mfa_recovery_decisions'] as $table) {
            foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'] as $privilege) {
                $this->assertFalse((bool) DB::selectOne('SELECT has_table_privilege(current_user, ?, ?) AS allowed', ['public.'.$table, $privilege])->allowed);
            }
            $this->assertFalse((bool) DB::selectOne("SELECT has_any_column_privilege(current_user, ?, 'SELECT,INSERT,UPDATE,REFERENCES') AS allowed", ['public.'.$table])->allowed);
        }
    }

    public function test_mfa_recovery_case_decision_history_rejects_self_approval_and_invalid_order(): void
    {
        $target = $this->user(true);
        $verifier = $this->user(true);
        $approver = $this->user(true);
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $owner->beginTransaction();
        try {
            $id = (string) Str::ulid();
            $owner->table('mfa_recovery_cases')->insert([
                'id' => $id, 'target_user_id' => $target->id, 'realm' => 'platform',
                'security_version' => (int) $target->security_version,
                'recovery_generation' => (int) $target->recovery_generation,
                'created_at' => now(), 'expires_at' => now()->addMinutes(10),
            ]);
            $record = function (User $actor, string $decision) use ($owner, $id): void {
                $owner->table('mfa_recovery_decisions')->insert([
                    'case_id' => $id, 'decision' => $decision, 'actor_user_id' => $actor->id,
                    'actor_security_version' => (int) $actor->security_version,
                    'actor_recovery_generation' => (int) $actor->recovery_generation,
                ]);
            };
            // Nested transactions isolate expected PostgreSQL trigger failures.
            $deny = function (\Closure $operation) use ($owner): void {
                try {
                    $owner->transaction($operation);
                    $this->fail('Invalid recovery decision/history mutation accepted.');
                } catch (QueryException $denied) {
                    $this->assertSame('P0001', (string) $denied->getCode());
                }
            };
            $deny(fn () => $record($approver, 'approved'));
            $deny(fn () => $record($target, 'verified'));
            $record($verifier, 'verified');
            $deny(fn () => $record($verifier, 'approved'));
            $deny(fn () => $record($target, 'approved'));
            $deny(fn () => $record($verifier, 'verified'));
            $record($approver, 'approved');
            $deny(fn () => $record($verifier, 'rejected'));
            $deny(fn () => $owner->table('mfa_recovery_decisions')->where('case_id', $id)->delete());
            $deny(fn () => $owner->table('mfa_recovery_cases')->where('id', $id)->update(['expires_at' => now()->addHour()]));
            $deny(fn () => $owner->statement('TRUNCATE public.mfa_recovery_decisions'));
            $this->assertSame(2, $owner->table('mfa_recovery_decisions')->where('case_id', $id)->count());
            // Recording both decisions never mutates a factor or creates a session.
            $fresh = $target->fresh();
            $this->assertSame($target->mfa_secret, $fresh->mfa_secret);
            $this->assertSame((int) $target->security_version, (int) $fresh->security_version);
        } finally {
            $owner->rollBack();
        }
    }

    public function test_mfa_recovery_case_expiry_and_rejection_are_terminal(): void
    {
        $target = $this->user();
        $actor = $this->user(true);
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $owner->beginTransaction();
        try {
            foreach ([true, false] as $expired) {
                $id = (string) Str::ulid();
                $owner->table('mfa_recovery_cases')->insert([
                    'id' => $id, 'target_user_id' => $target->id, 'realm' => 'organization',
                    'security_version' => (int) $target->security_version,
                    'recovery_generation' => (int) $target->recovery_generation,
                    'created_at' => now()->subMinutes(20),
                    'expires_at' => $expired ? now()->subMinute() : now()->addMinute(),
                ]);
                $row = ['case_id' => $id, 'decision' => 'rejected', 'actor_user_id' => $actor->id,
                    'actor_security_version' => (int) $actor->security_version,
                    'actor_recovery_generation' => (int) $actor->recovery_generation];
                if (! $expired) {
                    $owner->table('mfa_recovery_decisions')->insert($row);
                }
                $row['decision'] = 'verified';
                try {
                    $owner->transaction(fn () => $owner->table('mfa_recovery_decisions')->insert($row));
                    $this->fail('Expired or rejected case accepted verification.');
                } catch (QueryException $denied) {
                    $this->assertSame('P0001', (string) $denied->getCode());
                }
                $this->assertSame($expired ? 0 : 1, $owner->table('mfa_recovery_decisions')->where('case_id', $id)->count());
            }
        } finally {
            $owner->rollBack();
        }
    }
    public function test_scoped_recovery_corrupt_hash_denies_reset_and_does_not_poison_worker(): void
    {
        $badUser = $this->user();
        $goodUser = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $this->setWebLoginRealm(true);
        config(['foundation.scoped_recovery_test_enabled' => true]);
        $owner->beginTransaction();
        try {
            $owner->table('scoped_recovery_requests')->delete();
            $service = app(\App\Services\ScopedRecoveryTokens::class);
            $worker = app(\App\Services\ScopedRecoveryWorker::class);
            foreach ([$badUser, $goodUser] as $i => $u) {
                $owner->table('scoped_recovery_requests')->insert([
                    'id' => (string) Str::ulid(),
                    'encrypted_payload' => Crypt::encryptString(json_encode(['email' => $u->email, 'realm' => 'organization'], JSON_THROW_ON_ERROR)),
                    'created_at' => now()->subMinutes(3), 'available_at' => now()->subMinutes(2 - $i),
                    'expires_at' => now()->addMinutes(10),
                ]);
                $this->assertTrue($worker->prepareOne());
            }
            $badRow = $owner->table('scoped_recovery_requests')->where('phase', 'ready')->orderBy('available_at')->first();
            $payload = json_decode(Crypt::decryptString($badRow->encrypted_payload), true, 8, JSON_THROW_ON_ERROR);
            $this->assertSame($badUser->email, $payload['email']);
            $token = $payload['token'];
            $this->assertTrue($service->isCurrent($badUser->email, 'organization', $token));
            foreach (['invalid-hash', password_hash($token, PASSWORD_BCRYPT, ['cost' => 4])] as $badHash) {
                $owner->table('scoped_recovery_tokens')->where('user_id', $badUser->id)->update(['token_hash' => $badHash]);
                $this->assertFalse($service->isCurrent($badUser->email, 'organization', $token));
                $this->assertFalse($service->redeem($badUser->email, 'organization', $token, 'NewSynthetic!Password456'));
                $this->assertSame($badUser->password, $badUser->fresh()->password);
            }
            $claim = $worker->claimOne();
            $this->assertNotNull($claim);
            $this->assertSame($goodUser->email, $claim['email']);
            $this->assertFalse($owner->table('scoped_recovery_requests')->where('id', $badRow->id)->exists());
            $this->assertTrue($service->isCurrent($goodUser->email, 'organization', $claim['token']));
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }

    public function test_legacy_queue_preserves_lowercase_laravel_identity_id(): void
    {
        $u = $this->user();
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $this->assertSame(strtolower($u->id), $u->id);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('owner');
        $owner->beginTransaction();
        try {
            $owner->table('recovery_requests')->delete();
            $queue = app(\App\Services\LegacyRecoveryQueue::class);
            $queue->enqueue($u->email);
            $this->assertTrue($queue->prepareOne());
            $claim = $queue->claimOne();
            $this->assertNotNull($claim);
            $binding = $owner->table('password_reset_tokens')->where('email', $u->email)->first();
            $this->assertNotNull($binding);
            $this->assertSame($u->id, $binding->user_id);
            \Illuminate\Support\Facades\Notification::fake();
            $queue->deliver($claim);
            \Illuminate\Support\Facades\Notification::assertSentTo($u, \Illuminate\Auth\Notifications\ResetPassword::class);
        } finally {
            $owner->rollBack();
            DB::setDefaultConnection($previous);
        }
    }
    public function test_runtime_boundary_rejects_destructive_tenant_privileges_and_policy_drift(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $boundary = app(\App\Security\RuntimeDatabaseBoundary::class);
        $this->assertTrue($boundary->allows());
        // Disposable test schema only. Separate committed DDL is necessary
        // for the restricted connection to observe catalog changes.
        $owner->statement('GRANT TRUNCATE ON public.organizations TO li_app');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('REVOKE TRUNCATE ON public.organizations FROM li_app');
        }
        $this->assertTrue($boundary->allows());
        $owner->statement('CREATE POLICY synthetic_extra_policy ON public.organizations USING (true) WITH CHECK (true)');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('DROP POLICY synthetic_extra_policy ON public.organizations');
        }
        $this->assertTrue($boundary->allows());
        $owner->statement('ALTER POLICY tenant_scope ON public.organizations RENAME TO synthetic_renamed_policy');
        try {
            $this->assertFalse($boundary->allows());
        } finally {
            $owner->statement('ALTER POLICY synthetic_renamed_policy ON public.organizations RENAME TO tenant_scope');
        }
        $this->assertTrue($boundary->allows());
    }

    public function test_runtime_boundary_rejects_disabled_security_trigger(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $boundary = app(\App\Security\RuntimeDatabaseBoundary::class);
        $this->assertTrue($boundary->allows());
        foreach ([
            ['public.users', 'user_recovery_generation'],
            ['public.password_reset_tokens', 'legacy_recovery_no_update'],
            ['public.audit_events', 'audit_append_only'],
        ] as [$table, $trigger]) {
            $owner->statement("ALTER TABLE $table DISABLE TRIGGER $trigger");
            try {
                $this->assertFalse($boundary->allows());
            } finally {
                $owner->statement("ALTER TABLE $table ENABLE TRIGGER $trigger");
            }
            $this->assertTrue($boundary->allows());
        }
    }

    public function test_identity_security_version_must_be_positive_on_insert(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        foreach ([0, -1] as $version) {
            try {
                $owner->transaction(fn () => $owner->table('users')->insert([
                    'id' => (string) Str::ulid(),
                    'status' => 'active', 'security_version' => $version,
                    'created_at' => now(), 'updated_at' => now(),
                ]));
                $this->fail('Nonpositive identity version accepted.');
            } catch (QueryException $denied) {
                $this->assertSame('23514', (string) $denied->getCode());
            }
        }
    }
    public function test_lowercase_tenant_and_membership_ids_preserve_exact_scope_and_authorization(): void
    {
        $owner = DB::connection('owner');
        $this->assertSame('li_test', $owner->getDatabaseName());
        $admin = $this->user();
        $staff = $this->user();
        $outsider = $this->user();
        $platform = $this->user(true);
        // Explicit lowercase fixtures exercise the supported storage format
        // independently of the casing chosen by Str::ulid().
        $org = strtolower((string) Str::ulid());
        $adminMember = strtolower((string) Str::ulid());
        $staffMember = strtolower((string) Str::ulid());
        $this->assertNotSame(strtoupper($org), $org);
        $owner->transaction(function () use ($owner, $admin, $staff, $platform, $org, $adminMember, $staffMember): void {
            $owner->table('organizations')->insert([
                'id' => $org, 'type' => 'laboratory', 'display_name' => 'Synthetic lowercase lab',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $owner->table('organization_modules')->insert([
                'organization_id' => $org, 'module_key' => 'laboratory', 'status' => 'enabled',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ([[$admin, $adminMember, 'organization_admin', ['organization.read', 'staff.revoke']],
                [$staff, $staffMember, 'staff', ['organization.read']]] as [$user, $member, $key, $permissions]) {
                $role = strtolower((string) Str::ulid());
                $owner->table('organization_memberships')->insert([
                    'id' => $member, 'organization_id' => $org, 'user_id' => $user->id,
                    'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $owner->table('roles')->insert([
                    'id' => $role, 'organization_id' => $org, 'key' => $key,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($permissions as $permission) {
                    $owner->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => $permission]);
                }
                $owner->table('role_assignments')->insert([
                    'id' => (string) Str::ulid(), 'organization_id' => $org,
                    'membership_id' => $member, 'role_id' => $role, 'module_key' => 'laboratory',
                    'granted_by_user_id' => $platform->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        [$otherOrg, $otherMember] = $this->provision($platform, $outsider);
        $this->setWebLoginRealm(true);
        $this->signIn($admin);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->getJson('/api/v1/organizations/'.$org)->assertOk()->assertJson(['id' => $org]);
        $this->getJson('/api/v1/organizations/'.strtoupper($org))->assertForbidden();
        $this->getJson('/api/v1/organizations/'.$otherOrg)->assertForbidden();
        $this->getJson('/api/v1/organizations/'.str_repeat('Z', 26))->assertNotFound();
        $headers = ['X-CSRF-TOKEN' => 'synthetic-csrf-token'];
        $this->deleteJson('/api/v1/organizations/'.$org.'/memberships/'.$otherMember, [], $headers)->assertNotFound();
        $this->deleteJson('/api/v1/organizations/'.$org.'/memberships/'.$adminMember, [], $headers)->assertForbidden();
        $this->deleteJson('/api/v1/organizations/'.$org.'/memberships/'.$staffMember, [], $headers)->assertNoContent();
        $this->assertSame('active', $owner->table('organization_memberships')->where('id', $otherMember)->value('status'));
        $this->assertSame('suspended', $owner->table('organization_memberships')->where('id', $staffMember)->value('status'));
        $this->signIn($staff);
        $this->withSession(['web_login_realm' => 'organization']);
        $this->getJson('/api/v1/organizations/'.$org)->assertForbidden();
        $this->assertSame(0, DB::table('organization_memberships')->count());
    }
}
