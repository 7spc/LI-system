<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Domain\Registration\ManagerSetupIssuer;
use App\Domain\Registration\NewManagerEnrollment;
use App\Domain\Registration\SyntheticInitialEmailDelivery;
use App\Domain\Registration\SyntheticLaboratoryIntake;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\Mime\Email;

final class LaboratoryReviewQueueTest extends TestCase
{
    private const PATH = '/platform/laboratory-applications';

    private const CONFIRM = '/registration/email-confirmation';

    private const SETUP = '/registration/manager-setup';

    private const EXISTING_LOCK = 'lab_registration.lock_existing_manager_activation(text, text, bigint)';

    private const EXISTING_START = 'lab_registration.record_existing_manager_activation(text, text, bigint, text, bigint, lab_registration.ref)';

    private const ACTIVATION = 'lab_registration.lock_new_manager_activation(text)';

    private const START = 'lab_registration.record_new_manager_activation(text, text, text, bigint, lab_registration.ref)';

    private const STAGE = 'lab_registration.check_or_stage_new_manager_enrollment(text, text, text, bigint, lab_registration.ref)';

    private const REDEEM = 'lab_registration.redeem_new_manager_setup_ticket(lab_registration.ref, lab_registration.ref, text, text, lab_registration.ref)';

    private const CONFIRMER = 'lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)';

    private const READER = 'lab_registration.read_review_queue(text, bigint, bigint, text, text)';

    private const DECISION_VIEW = 'lab_registration.read_laboratory_approval(text, bigint, bigint, text, text)';

    private const APPROVER = 'lab_registration.approve_laboratory_application(text, bigint, bigint, text, bigint, text, text, text)';

    private const ATTESTER = 'lab_registration.attest_laboratory_evidence(text, bigint, bigint, text, bigint, text, text, text, text, text, text, text)';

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
        config(['database.connections.queue_owner' => $config, 'database.connections.queue_racer' => $config]);
        $this->owner = DB::connection('queue_owner');
        $this->owner->table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
            ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
        config(['foundation.web_realm_separation_enabled' => true]);

        try {
            $this->exerciseQueue();
        } finally {
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::EXISTING_START.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::EXISTING_LOCK.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::START.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::ACTIVATION.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::STAGE.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::REDEEM.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::ATTESTER.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::APPROVER.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::DECISION_VIEW.' FROM li_app');
            $this->owner->statement('REVOKE ALL ON FUNCTION '.self::CONFIRMER.' FROM li_app');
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
        // Keep the previous/current/next TOTP steps in one live time window.
        $remaining = 30 - (time() % 30);
        if ($remaining <= 5) {
            sleep($remaining);
        }
        $approvalStep = intdiv(time(), 30);
        $this->mfa($totp, $approvalStep - 1);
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
        $confirmedCase = $this->confirmIssuedCase($operator);
        $pending = [$confirmedCase];
        for ($i = 0; $i < 50; $i++) {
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
        self::assertSame(2, $this->reads($operator));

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
        self::assertSame(3, $this->reads($operator));
        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_queue_audit
            CHECK (event <> 'registration.review_queue.viewed') NOT VALID");
        try {
            $this->get(self::PATH)->assertStatus(503)->assertDontSee($pending[0]);
            self::assertSame(3, $this->reads($operator));
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_queue_audit');
        }

        $setup = $this->approveIssuedCase($confirmedCase, $totp, $approvalStep, $operator);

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
        $this->get('http://127.0.0.1'.self::PATH.'/'.$confirmedCase.'/approval')->assertForbidden();
        self::assertSame(0, $this->reads($ordinary));
        $this->post('/api/v1/auth/logout', ['_token' => session()->token()])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->redeemIssuedTicket($setup);
        $this->owner->table('lab_registration.review_evidence')->insert($this->location + [
            'application_id' => $setup['case'], 'revision' => 3, 'state' => 'submitted',
            'email_verification_ref' => $setup['challenge'], 'duplicate_state' => 'unchecked',
        ]);
        [$freshOperator, $freshTotp] = $this->operator(true);
        $this->postIdentity('platform/auth/login', $freshOperator)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->mfa($freshTotp);
        $this->get('http://127.0.0.1'.self::PATH.'/'.$setup['case'].'/approval')->assertOk()
            ->assertSee('لازم تنلغي الموافقة السابقة')->assertDontSee('سجّل الموافقة');
        self::assertSame(5, $this->owner->table('audit_events')
            ->where('event', 'registration.approval_candidate.viewed')->whereNull('target_id')->count());
    }

    /** @return array{case: string, challenge: string, proof: string} */
    private function approveIssuedCase(string $case, string $totp, int $step, User $operator): array
    {
        $url = 'http://127.0.0.1'.self::PATH.'/'.$case.'/approval';
        $this->get($url)->assertNotFound();
        config(['laboratory_approval.enabled' => true]);
        $this->get($url)->assertStatus(503);
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::DECISION_VIEW.' TO li_app');
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::APPROVER.' TO li_app');
        $this->get($url)->assertOk()->assertSee('تأكيد الإيميل وحده ما يكفي')->assertDontSee('سجّل الموافقة');
        $this->get('http://127.0.0.1'.self::PATH.'/'.str_repeat('0', 26).'/approval')
            ->assertOk()->assertSee('الطلب موقوف للمطابقة')->assertDontSee('سجّل الموافقة');

        $codes = new Google2FA;
        $payload = ['revision' => '1', 'tier' => 'gold', 'term' => 'yearly', '_token' => session()->token(),
            'code' => $codes->oathTotp($totp, $step)];
        $this->post($url, array_diff_key($payload, ['_token' => true]))->assertStatus(419);
        $evidenceUrl = str_replace('/approval', '/evidence', $url);
        $issuer = $this->id();
        $number = '00-SYNTHETIC/43';
        $claim = $payload + ['issuer' => $issuer, 'licence' => $number, 'licence_checked' => 'yes', 'authority_checked' => 'yes'];
        $this->get($url)->assertOk()->assertDontSee('سجّل نتيجة التحقق');
        $key = random_bytes(32);
        config(['laboratory_evidence.enabled' => true, 'laboratory_evidence.matching_key' => base64_encode($key)]);
        $keyTag = hash_hmac('sha256', 'registration.licence.matching-key.v1', $key);
        $this->owner->table('lab_registration.verified_licence_issuers')->insert([
            'id' => $issuer, 'accepting_reviews' => true, 'matching_key_tag' => $keyTag,
        ]);
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::ATTESTER.' TO li_app');
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.licence_review_claims', 'SELECT') AS claims,
            has_table_privilege(current_user, 'lab_registration.review_evidence', 'INSERT') AS evidence");
        self::assertFalse($acl->claims);
        self::assertFalse($acl->evidence);
        $this->post($evidenceUrl, array_diff_key($claim, ['_token' => true]))->assertStatus(419);
        $this->post($evidenceUrl, array_diff_key($claim, ['authority_checked' => true]))->assertUnprocessable();
        $this->post($evidenceUrl, $claim)->assertStatus(303);
        $firstClaim = $this->owner->table('lab_registration.licence_review_claims')->where('application_id', $case)->first();
        self::assertSame(hash_hmac('sha256', "registration.licence.v1\0".$issuer."\0".$number, $key), $firstClaim->fingerprint);
        $this->exerciseMatching($operator, $issuer, $firstClaim->fingerprint, $keyTag);
        $evidence = $this->owner->table('lab_registration.review_evidence')->where('application_id', $case)->orderByDesc('revision')->first();
        self::assertSame('clear', $evidence->duplicate_state);
        self::assertNotSame($evidence->licence_check_ref, $evidence->authority_check_ref);
        $this->assertDatabaseHas('audit_events', ['event' => 'registration.evidence.attested', 'target_id' => $case], 'queue_owner');
        $this->get($url)->assertOk()->assertSee('سجّل الموافقة')->assertDontSee($evidence->email_verification_ref);
        $payload['revision'] = '2';
        $this->post($url, $payload)->assertForbidden();
        $ticketIssuer = app(ManagerSetupIssuer::class);
        self::assertNull($ticketIssuer->prepare($this->owner, $case, 1));
        $payload['code'] = $codes->oathTotp($totp, $step + 1);
        $this->post($url, $payload)->assertOk()->assertSee('المختبر والاشتراك بانتظار التفعيل');
        $this->get(self::PATH)->assertOk()->assertDontSee($case);

        $decisions = $this->owner->table('lab_registration.approval_decisions')->where('application_id', $case);
        self::assertSame(1, $decisions->count());
        $decision = $decisions->first();
        self::assertSame(2, $decision->evidence_revision);
        self::assertSame('gold', $decision->tier);
        self::assertSame('yearly', $decision->term);
        self::assertNull($ticketIssuer->prepare($this->owner, $case, 2));
        $proof = $ticketIssuer->prepare($this->owner, $case, 1);
        self::assertIsString($proof);
        $ticket = $this->owner->table('lab_registration.manager_setup_tickets')->where('application_id', $case)->sole();
        self::assertSame(hash('sha256', $proof), $ticket->proof_digest);
        self::assertSame($evidence->email_verification_ref, $ticket->recipient_challenge);
        self::assertNull($ticket->existing_manager_id);
        self::assertSame(900, strtotime($ticket->expires_at) - strtotime($ticket->issued_at));
        self::assertNull($ticketIssuer->prepare($this->owner, $case, 1));
        $grants = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.manager_setup_tickets', 'SELECT') AS ticket_read,
            has_function_privilege(current_user,'lab_registration.prepare_manager_setup_ticket(text,bigint,text)','EXECUTE') AS issue");
        self::assertFalse($grants->ticket_read);
        self::assertFalse($grants->issue);
        $target = $this->owner->table('lab_registration.approval_cases')->where('application_id', $case)->value('target_organization_id');
        self::assertFalse($this->owner->table('organizations')->where('id', $target)->exists());
        $this->owner->beginTransaction();
        try {
            $this->owner->table('lab_registration.review_evidence')->insert($this->location + [
                'application_id' => $case, 'revision' => 3, 'state' => 'submitted',
                'email_verification_ref' => $evidence->email_verification_ref, 'duplicate_state' => 'unchecked',
            ]);
            $result = $this->owner->selectOne('SELECT lab_registration.redeem_new_manager_setup_ticket(?, ?, ?, ?, ?) AS redeemed',
                [$case, $ticket->recipient_challenge, hash('sha256', $proof), hash('sha256', random_bytes(32)), $this->id()], false);
            self::assertFalse($result->redeemed);
            self::assertNull($ticketIssuer->prepare($this->owner, $case, 1));
        } finally {
            $this->owner->rollBack();
        }

        return ['case' => $case, 'challenge' => $ticket->recipient_challenge, 'proof' => $proof];
    }

    /** @param array{case: string, challenge: string, proof: string} $setup */
    private function redeemIssuedTicket(array $setup): void
    {
        $url = 'http://127.0.0.1'.self::SETUP;
        $this->get($url)->assertNotFound();
        config(['laboratory_manager_setup.enabled' => true]);
        $this->get($url, ['Forwarded' => 'for=192.0.2.10'])->assertNotFound();
        $this->get($url.'/credentials')->assertNotFound();
        $page = $this->get($url)->assertOk()
            ->assertSee('ابدأ الإعداد')->assertDontSee($setup['proof']);
        self::assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $receipts = $this->owner->table('lab_registration.new_manager_setup_receipts');
        self::assertSame(0, $receipts->count());
        $payload = $setup + ['_token' => session()->token()];
        $this->post($url, $setup)->assertStatus(419);
        $this->post($url, $payload)->assertStatus(503)->assertExactJson(['redeemed' => false]);
        $this->owner->unprepared(<<<'SQL'
CREATE ROLE li_setup_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
GRANT USAGE ON SCHEMA public, lab_registration TO li_setup_fixture;
GRANT SELECT (id, mode, epoch), UPDATE (id) ON public.web_login_mode_state TO li_setup_fixture;
GRANT SELECT (application_id, existing_manager_id), UPDATE (application_id)
    ON lab_registration.approval_cases TO li_setup_fixture;
GRANT SELECT ON lab_registration.manager_setup_tickets, lab_registration.current_reviewed_approvals,
    lab_registration.licence_review_claims, lab_registration.review_evidence,
    lab_registration.initial_email_challenges TO li_setup_fixture;
GRANT INSERT, SELECT (application_id, approval_revision)
    ON lab_registration.new_manager_setup_receipts TO li_setup_fixture;
GRANT INSERT (id, event, target_id) ON public.audit_events TO li_setup_fixture;
SQL);
        $this->owner->statement('ALTER FUNCTION '.self::REDEEM.' OWNER TO li_setup_fixture');
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::REDEEM.' TO li_app');
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.new_manager_setup_receipts', 'SELECT') AS receipt_read,
            has_table_privilege(current_user, 'lab_registration.new_manager_setup_receipts', 'INSERT') AS receipt_write");
        self::assertFalse($acl->receipt_read);
        self::assertFalse($acl->receipt_write);
        $this->post($url, array_diff_key($payload, ['proof' => true]))->assertUnprocessable();
        $this->post($url, array_replace($payload, ['challenge' => $this->id()]))->assertUnprocessable();
        self::assertSame(0, $receipts->count());
        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_redemption_audit
            CHECK (event <> 'registration.manager_setup.redeemed') NOT VALID");
        try {
            $this->post($url, $payload)->assertStatus(503);
            self::assertSame(0, $receipts->count());
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_redemption_audit');
        }

        $racer = DB::connection('queue_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            $this->owner->table('lab_registration.approval_cases')->where('application_id', $setup['case'])->lockForUpdate()->sole();
            try {
                $racer->selectOne('SELECT lab_registration.redeem_new_manager_setup_ticket(?, ?, ?, ?, ?)',
                    [$setup['case'], $setup['challenge'], hash('sha256', $setup['proof']),
                        hash('sha256', random_bytes(32)), $this->id()], false);
                self::fail('Redemption must wait for a concurrent writer on the same case.');
            } catch (QueryException $e) {
                self::assertSame('55P03', $e->getCode());
            }
        } finally {
            $this->owner->rollBack();
        }
        self::assertSame(0, $receipts->count());

        $usersBefore = $this->owner->table('users')->count();
        $labsBefore = $this->owner->table('organizations')->count();
        $oldSession = session()->getId();
        $this->post($url, $payload)->assertOk()->assertExactJson(['redeemed' => true]);
        self::assertNotSame($oldSession, session()->getId());
        $flow = app(NewManagerEnrollment::class)->resolve(session()->driver());
        self::assertNotNull($flow);
        self::assertNotSame(hash('sha256', $setup['proof']), $flow['digest']);
        self::assertStringNotContainsString($flow['secret'], session()->get(NewManagerEnrollment::SESSION));
        $receipt = $receipts->sole();
        self::assertSame($flow['digest'], $receipt->continuation_digest);
        self::assertSame($setup['case'], $receipt->application_id);
        self::assertSame(1, $receipt->approval_revision);
        self::assertSame($this->owner->table('web_login_mode_state')->where('id', 1)->value('epoch'), $receipt->login_epoch);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post($url, $setup + ['_token' => session()->token()])->assertUnprocessable();
        $this->stageManagerCredentials($url.'/credentials', $setup['case'], $flow);
        self::assertSame($usersBefore, $this->owner->table('users')->count());
        self::assertSame($labsBefore, $this->owner->table('organizations')->count());
        $this->activateManager($url.'/activate', $setup['case'], $flow);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get('/api/v1/auth/me')->assertUnauthorized();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post($url, $setup + ['_token' => session()->token()])->assertUnprocessable();
        self::assertSame(1, $receipts->count());
        self::assertSame(1, $this->owner->table('audit_events')->where('event', 'registration.manager_setup.redeemed')
            ->where('target_id', $setup['case'])->whereNull('actor_id')->count());
        self::assertSame($usersBefore + 1, $this->owner->table('users')->count());
        self::assertSame($labsBefore + 2, $this->owner->table('organizations')->count());
    }

    /** @param array{digest: string, secret: string} $flow */
    private function stageManagerCredentials(string $url, string $case, array $flow): void
    {
        $this->get($url)->assertServiceUnavailable()->assertDontSee($flow['secret']);
        $this->owner->unprepared(<<<'SQL'
GRANT SELECT ON lab_registration.new_manager_setup_receipts TO li_setup_fixture;
GRANT INSERT, SELECT (application_id, approval_revision)
    ON lab_registration.new_manager_enrollment_drafts TO li_setup_fixture;
SQL);
        $this->owner->statement('ALTER FUNCTION '.self::STAGE.' OWNER TO li_setup_fixture');
        $this->owner->statement('GRANT EXECUTE ON FUNCTION '.self::STAGE.' TO li_app');
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.new_manager_enrollment_drafts', 'SELECT') AS draft_read,
            has_table_privilege(current_user, 'lab_registration.new_manager_enrollment_drafts', 'INSERT') AS draft_write");
        self::assertFalse($acl->draft_read);
        self::assertFalse($acl->draft_write);
        $this->owner->beginTransaction();
        try {
            $this->owner->statement("UPDATE web_login_mode_state SET mode = 'legacy', epoch = epoch + 1");
            $this->owner->statement("UPDATE web_login_mode_state SET mode = 'separated', epoch = epoch + 1");
            self::assertFalse(app(NewManagerEnrollment::class)->available($this->owner, $flow['digest']));
        } finally {
            $this->owner->rollBack();
        }

        $page = $this->get($url)->assertOk()->assertSee($flow['secret']);
        self::assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $shadow = clone session()->driver();
        $shadow->setId(str_repeat('a', 40));
        self::assertNull(app(NewManagerEnrollment::class)->resolve($shadow));

        $codes = new Google2FA;
        $current = $codes->getCurrentOtp($flow['secret']);
        $invalid = str_pad((string) (((int) $current + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        while ($codes->verifyKey($flow['secret'], $invalid, 1)) {
            $invalid = str_pad((string) (((int) $invalid + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        }
        $payload = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => $current];
        $this->post($url, $payload)->assertStatus(419);
        $payload['_token'] = session()->token();
        $drafts = $this->owner->table('lab_registration.new_manager_enrollment_drafts');
        $this->post($url, array_replace($payload, ['code' => $invalid]))->assertUnprocessable();
        self::assertSame(0, $drafts->count());

        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_enrollment_audit
            CHECK (event <> 'registration.manager_setup.enrollment_verified') NOT VALID");
        try {
            $this->post($url, $payload)->assertServiceUnavailable();
            self::assertSame(0, $drafts->count());
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_enrollment_audit');
        }
        $payload['code'] = $codes->oathTotp($flow['secret'], intdiv(time(), 30) - 1);
        $this->post($url, $payload)->assertOk()->assertSee('تم التحقق من الإعداد')
            ->assertDontSee(self::PASSWORD)->assertDontSee($flow['secret']);
        $draft = $drafts->sole();
        self::assertSame($case, $draft->application_id);
        self::assertSame(1, $draft->approval_revision);
        self::assertTrue(Hash::check(self::PASSWORD, $draft->password_hash));
        self::assertSame($flow['secret'], Crypt::decryptString($draft->mfa_ciphertext));
        self::assertGreaterThan(0, $draft->mfa_last_step);
        $this->post($url, $payload)->assertUnprocessable();
        $this->get($url)->assertNotFound();
        self::assertSame(1, $drafts->count());
        self::assertSame(1, $this->owner->table('audit_events')
            ->where('event', 'registration.manager_setup.enrollment_verified')->where('target_id', $case)->count());
    }

    /** @param array{digest: string, secret: string} $flow */
    private function activateManager(string $url, string $case, array $flow): void
    {
        $this->get($url)->assertNotFound();
        config(['laboratory_manager_setup.activation_enabled' => true]);
        $this->get($url)->assertServiceUnavailable();
        $this->owner->unprepared(<<<'SQL'
GRANT SELECT (first_organization_id, target_organization_id)
    ON lab_registration.approval_cases TO li_setup_fixture;
GRANT SELECT ON lab_registration.approval_decisions, lab_registration.initial_email_recipients,
    lab_registration.new_manager_enrollment_drafts TO li_setup_fixture;
GRANT SELECT (application_id), INSERT ON lab_registration.manager_activation_receipts TO li_setup_fixture;
GRANT SELECT ON organizations, organization_memberships, role_assignments, roles, organization_modules TO li_setup_fixture;
GRANT SELECT (id, status, password, mfa_secret, mfa_confirmed_at, email_verified_at, mfa_last_step) ON users TO li_setup_fixture;
GRANT INSERT (actor_id, organization_id) ON audit_events TO li_setup_fixture;
SQL);
        foreach ([self::ACTIVATION, self::START] as $capability) {
            $this->owner->statement('ALTER FUNCTION '.$capability.' OWNER TO li_setup_fixture');
            $this->owner->statement('GRANT EXECUTE ON FUNCTION '.$capability.' TO li_app');
        }
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.manager_activation_receipts', 'SELECT') AS receipt_read,
            has_table_privilege(current_user, 'lab_registration.manager_activation_receipts', 'INSERT') AS receipt_write");
        self::assertFalse($acl->receipt_read);
        self::assertFalse($acl->receipt_write);
        $this->get($url)->assertOk()->assertSee('فعّل المختبر التجريبي')->assertDontSee($flow['secret']);
        $draft = $this->owner->table('lab_registration.new_manager_enrollment_drafts')->where('application_id', $case)->sole();
        $totp = new Google2FA;
        $replayed = $totp->oathTotp($flow['secret'], $draft->mfa_last_step);
        $fresh = $totp->oathTotp($flow['secret'], $draft->mfa_last_step + 1);
        $this->post($url, ['code' => $fresh])->assertStatus(419);
        $token = session()->token();
        $this->post($url, ['code' => $replayed, '_token' => $token])->assertUnprocessable();
        $this->post($url, ['code' => $fresh, '_token' => $token, 'tier' => 'diamond'])->assertUnprocessable();
        $racer = DB::connection('queue_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            $this->owner->selectOne('SELECT case_ref FROM lab_registration.lock_new_manager_activation(?)', [$flow['digest']], false);
            try {
                $racer->selectOne('SELECT case_ref FROM lab_registration.lock_new_manager_activation(?)', [$flow['digest']], false);
                self::fail('Activation writers must serialize at the application row.');
            } catch (QueryException $exception) {
                self::assertSame('55P03', $exception->getCode());
            }
        } finally {
            $this->owner->rollBack();
        }
        $receipt = $this->owner->table('lab_registration.manager_activation_receipts');
        $tenant = strtolower($this->owner->table('lab_registration.approval_cases')->where('application_id', $case)->value('target_organization_id'));
        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_activation_audit
            CHECK (event <> 'registration.manager_setup.activated') NOT VALID");
        try {
            $this->post($url, ['code' => $fresh, '_token' => $token])->assertServiceUnavailable();
            self::assertFalse($this->owner->table('organizations')->where('id', $tenant)->exists());
            self::assertSame(0, $receipt->count());
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_activation_audit');
        }
        $oldSession = session()->getId();
        $done = $this->post($url, ['code' => $fresh, '_token' => $token])->assertOk()
            ->assertSee('بدأ الاشتراك التجريبي')->assertDontSee($flow['secret']);
        self::assertStringContainsString('no-store', (string) $done->headers->get('Cache-Control'));
        self::assertNotSame($oldSession, session()->getId());
        $this->withCookie(config('session.cookie'), session()->getId());
        $started = $receipt->sole();
        self::assertSame($tenant, $started->organization_id);
        self::assertSame('gold', $started->tier);
        self::assertSame('yearly', $started->term);
        self::assertSame(1, $started->approval_revision);
        $manager = $this->owner->table('users')->where('id', $started->manager_id)->sole();
        self::assertTrue(Hash::check(self::PASSWORD, $manager->password));
        self::assertSame($draft->mfa_last_step + 1, $manager->mfa_last_step);
        self::assertCount(8, json_decode($manager->recovery_codes, true, 8, JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('organization_memberships', ['id' => $started->membership_id,
            'user_id' => $manager->id, 'organization_id' => $tenant, 'status' => 'active'], 'queue_owner');
        $this->assertDatabaseHas('role_assignments', ['membership_id' => $started->membership_id,
            'organization_id' => $tenant, 'module_key' => 'laboratory'], 'queue_owner');
        self::assertFalse(DB::table('organizations')->where('id', $tenant)->exists());
        $this->post($url, ['code' => $fresh, '_token' => session()->token()])->assertNotFound();
        self::assertSame($started->started_at, $receipt->sole()->started_at);
        self::assertSame(1, $this->owner->table('audit_events')
            ->where('event', 'registration.manager_setup.activated')->where('target_id', $case)->count());
        $this->postIdentity('auth/login', User::findOrFail($manager->id))->assertOk()->assertJson(['mfa_enrolled' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $orgRoute = '/api/v1/organizations/';
        $this->get($orgRoute.$tenant)->assertForbidden();
        $this->get('/registration/existing-manager/activate')->assertForbidden();
        $this->post('/api/v1/auth/mfa/challenge', ['code' => $fresh, '_token' => session()->token()])->assertUnprocessable();
        $codes = $done->viewData('codes');
        $this->post('/api/v1/auth/mfa/challenge', ['code' => $codes[0], '_token' => session()->token()])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get($orgRoute.$tenant)->assertOk()->assertJson(['id' => $tenant, 'status' => 'active']);
        $this->get($orgRoute.strtolower($this->id()))->assertForbidden();
        $this->get(self::PATH)->assertForbidden();
        $this->activateSecondLab($manager->id, $tenant, $flow['secret']);
        $this->post('/api/v1/auth/logout', ['_token' => session()->token()])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function activateSecondLab(string $manager, string $first, string $secret): void
    {
        $url = 'http://127.0.0.1/registration/existing-manager/activate';
        $this->get($url)->assertNotFound();
        config(['laboratory_manager_setup.existing_activation_enabled' => true]);
        $this->get($url)->assertOk()->assertSee('فعّل المختبر الثاني');
        $receipts = $this->owner->table('lab_registration.manager_activation_receipts');
        $firstReceipt = (array) (clone $receipts)->where('organization_id', $first)->sole();
        $firstOrg = (array) $this->owner->table('organizations')->where('id', $first)->sole();
        $firstGrant = (array) $this->owner->table('role_assignments')->where('organization_id', $first)
            ->where('membership_id', $firstReceipt['membership_id'])->sole();
        $managerBefore = (array) $this->owner->table('users')->where('id', $manager)->sole();

        $case = $this->id();
        $target = $this->id();
        $this->owner->table('lab_registration.approval_cases')->insert([
            'application_id' => $case, 'target_organization_id' => $target, 'existing_manager_id' => strtoupper($manager),
            'first_organization_id' => strtoupper($first),
        ]);
        $base = $this->location + ['application_id' => $case, 'revision' => 1,
            'state' => 'submitted', 'email_verification_ref' => $this->id(), 'duplicate_state' => 'unchecked'];
        $reviewer = strtoupper($firstGrant['granted_by_user_id']);
        $this->owner->table('lab_registration.review_evidence')->insert($base);
        $this->owner->table('lab_registration.review_evidence')->insert(array_replace($base, [
            'revision' => 2, 'licence_check_ref' => $this->id(), 'authority_check_ref' => $this->id(),
            'duplicate_state' => 'clear', 'duplicate_check_ref' => $this->id(), 'reviewer_id' => $reviewer,
        ]));
        $issuer = $this->owner->table('lab_registration.licence_review_claims')->oldest('application_id')->value('issuer_id');
        $this->owner->table('lab_registration.licence_review_claims')->insert([
            'application_id' => $case, 'evidence_revision' => 2, 'issuer_id' => $issuer, 'fingerprint' => hash('sha256', random_bytes(32)),
        ]);
        $this->owner->table('lab_registration.approval_decisions')->insert([
            'application_id' => $case, 'revision' => 1, 'evidence_revision' => 2, 'reviewer_id' => $reviewer,
            'operation_id' => $this->id(), 'event' => 'approved', 'tier' => 'silver', 'term' => 'monthly',
        ]);
        $proof = app(ManagerSetupIssuer::class)->prepare($this->owner, $case, 1);
        self::assertIsString($proof);
        $code = (new Google2FA)->oathTotp($secret, (int) $managerBefore['mfa_last_step'] + 1);
        $payload = ['token' => $proof, 'code' => $code, '_token' => session()->token()];
        $this->post($url, array_diff_key($payload, ['_token' => true]))->assertStatus(419);

        $this->owner->statement('GRANT SELECT (user_id, role_key) ON platform_role_assignments TO li_setup_fixture');
        foreach ([self::EXISTING_LOCK, self::EXISTING_START] as $capability) {
            $this->owner->statement('ALTER FUNCTION '.$capability.' OWNER TO li_setup_fixture');
            $this->owner->statement('GRANT EXECUTE ON FUNCTION '.$capability.' TO li_app');
        }
        $epoch = session()->get('web_login_epoch');
        $ticket = $this->owner->table('lab_registration.manager_setup_tickets')->where('application_id', $case)->sole();
        self::assertSame(hash('sha256', $proof), $ticket->proof_digest);
        self::assertSame(strtoupper($manager), $ticket->existing_manager_id);
        $snapshot = DB::selectOne('SELECT current_user AS role, (SELECT epoch FROM web_login_mode_state WHERE id=1) AS epoch');
        self::assertSame((string) $snapshot->epoch, $epoch);
        $live = DB::selectOne('SELECT case_ref FROM lab_registration.lock_existing_manager_activation(?, ?, ?)',
            [hash('sha256', $proof), $manager, $epoch]);
        $privileged = $this->owner->selectOne('SELECT case_ref FROM lab_registration.lock_existing_manager_activation(?, ?, ?)',
            [hash('sha256', $proof), $manager, $epoch], false);
        self::assertNotNull($privileged, 'Manager private capability denied the intended manager even for privileged caller.');
        self::assertNotNull($live, 'Manager private capability denied the intended manager for the web role.');
        $this->owner->beginTransaction();
        try {
            $variant = $manager === strtoupper($manager) ? strtolower($manager) : strtoupper($manager);
            $this->owner->table('users')->insert(['id' => $variant, 'email' => 'variant-'.strtolower($case).'@example.test',
                'password' => $managerBefore['password']]);
            self::assertNull($this->owner->selectOne('SELECT case_ref FROM lab_registration.lock_existing_manager_activation(?, ?, ?)',
                [hash('sha256', $proof), $manager, $epoch], false));
        } finally {
            $this->owner->rollBack();
        }
        $different = DB::selectOne('SELECT case_ref FROM lab_registration.lock_existing_manager_activation(?, ?, ?)',
            [hash('sha256', $proof), strtolower($this->id()), session()->get('web_login_epoch')]);
        self::assertNull($different);
        $this->post($url, array_replace($payload, ['token' => str_repeat('0', 64)]))->assertConflict();

        $grant = $this->owner->table('role_assignments')->where('id', $firstGrant['id']);
        $grant->update(['revoked_at' => now()]);
        try {
            $this->post($url, $payload)->assertConflict();
            self::assertSame(1, (clone $receipts)->count());
            self::assertSame($managerBefore['mfa_last_step'], $this->owner->table('users')->where('id', $manager)->value('mfa_last_step'));
        } finally {
            $grant->update(['revoked_at' => null]);
        }
        $this->owner->statement("ALTER TABLE audit_events ADD CONSTRAINT fixture_block_second_activation
            CHECK (event <> 'registration.manager_setup.existing_activated') NOT VALID");
        try {
            $this->post($url, $payload)->assertServiceUnavailable();
            self::assertFalse($this->owner->table('organizations')->where('id', strtolower($target))->exists());
            self::assertSame(1, (clone $receipts)->count());
        } finally {
            $this->owner->statement('ALTER TABLE audit_events DROP CONSTRAINT fixture_block_second_activation');
        }

        $this->post($url, $payload)->assertOk()->assertSee('بدأ اشتراك المختبر الثاني')->assertDontSee($proof);
        $second = (clone $receipts)->where('application_id', $case)->sole();
        self::assertSame('existing', $second->activation_path);
        self::assertSame($manager, $second->manager_id);
        self::assertSame(strtolower($target), $second->organization_id);
        self::assertSame('silver', $second->tier);
        self::assertSame('monthly', $second->term);
        $this->post($url, $payload)->assertConflict();
        self::assertSame($second->started_at, (clone $receipts)->where('application_id', $case)->value('started_at'));

        self::assertSame($firstReceipt, (array) (clone $receipts)->where('organization_id', $first)->sole());
        self::assertSame($firstOrg, (array) $this->owner->table('organizations')->where('id', $first)->sole());
        self::assertSame($firstGrant, (array) $grant->sole());
        $managerAfter = (array) $this->owner->table('users')->where('id', $manager)->sole();
        foreach (['email', 'password', 'mfa_secret', 'mfa_confirmed_at', 'recovery_codes', 'security_version'] as $key) {
            self::assertSame($managerBefore[$key], $managerAfter[$key]);
        }
        $this->get('/api/v1/organizations/'.$first)->assertOk();
        $this->get('/api/v1/organizations/'.strtolower($target))->assertOk();
    }

    private function exerciseMatching(User $actor, string $issuer, string $digest, string $keyTag): void
    {
        $match = $this->seedCase('submitted');
        $otherIssuer = $this->id();
        $this->owner->table('lab_registration.verified_licence_issuers')->insert([
            'id' => $otherIssuer, 'accepting_reviews' => true, 'matching_key_tag' => $keyTag,
        ]);
        $otherCase = $this->seedCase('submitted');
        $epoch = session()->get('web_login_epoch');
        $securityVersion = (int) $this->owner->table('users')->where('id', $actor->id)->value('security_version');
        $write = function (Connection $db, string $case, string $authority, string $hash, ?string $keyOverride = null) use ($actor, $epoch, $securityVersion, $keyTag): string {
            return $db->selectOne('SELECT lab_registration.attest_laboratory_evidence(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS outcome',
                [$actor->id, $securityVersion, $epoch, $case, 1, $authority, $hash, $keyOverride ?? $keyTag,
                    $this->id(), $this->id(), $this->id(), $this->id()], false)->outcome;
        };
        self::assertSame('unavailable', $write($this->owner, $match, $issuer, $digest, str_repeat('0', 64)));
        self::assertSame('held', $write($this->owner, $match, $issuer, $digest));
        self::assertSame('clear', $write($this->owner, $otherCase, $otherIssuer, $digest));
        self::assertSame('unavailable', $write($this->owner, $match, $issuer, $digest));

        $raceDigest = hash('sha256', random_bytes(32));
        $winner = $this->seedCase('submitted');
        $challenger = $this->seedCase('submitted');
        $racer = DB::connection('queue_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            self::assertSame('clear', $write($this->owner, $winner, $issuer, $raceDigest));
            try {
                $write($racer, $challenger, $issuer, $raceDigest);
                self::fail('The concurrent matching writer must wait for the first claim.');
            } catch (QueryException $e) {
                self::assertSame('55P03', $e->getCode());
            }
            $this->owner->commit();
        } finally {
            if ($this->owner->transactionLevel() > 0) {
                $this->owner->rollBack();
            }
        }
        self::assertSame('held', $write($racer, $challenger, $issuer, $raceDigest));
    }

    private function confirmIssuedCase(User $operator): string
    {
        $email = 'lab-'.Str::lower($this->id()).'@example.test';
        $intake = app(SyntheticLaboratoryIntake::class);
        $before = $this->owner->table('lab_registration.approval_cases')->count();
        try {
            $intake->submit($this->owner, $email, $this->location['governorate_id'],
                $this->location['district_id'], $this->id());
            self::fail('Unrelated geography must be denied.');
        } catch (QueryException $e) {
            self::assertSame('23503', $e->getCode());
        }
        self::assertSame($before, $this->owner->table('lab_registration.approval_cases')->count());
        $submitted = $intake->submit($this->owner, $email, $this->location['governorate_id'],
            $this->location['district_id'], $this->location['subdistrict_id']);
        $case = $submitted['case'];
        $challenge = $submitted['challenge'];
        $mailbox = new ArrayTransport;
        $delivery = app(SyntheticInitialEmailDelivery::class);
        self::assertSame('captured', $delivery->deliver($this->owner, $case, $mailbox));
        self::assertSame('skipped', $delivery->deliver($this->owner, $case, $mailbox));
        $message = $mailbox->messages()->sole()->getOriginalMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertSame($email, $message->getTo()[0]->getAddress());
        $link = trim(explode("\n", (string) $message->getTextBody(), 2)[1]);
        self::assertSame(self::CONFIRM, parse_url($link, PHP_URL_PATH));
        parse_str((string) parse_url($link, PHP_URL_FRAGMENT), $fields);

        $url = 'http://127.0.0.1'.self::CONFIRM;
        $this->get($url)->assertNotFound();
        config(['laboratory_confirmation.enabled' => true]);
        $this->get($url, ['X-Forwarded-For' => '192.0.2.10'])->assertNotFound();
        $this->get($url)->assertOk()->assertSee('أكّد الطلب')->assertDontSee($fields['proof']);
        $this->get(self::PATH)->assertOk()->assertDontSee($case);
        self::assertSame(1, $this->reads($operator));
        $this->post($url, $fields)->assertStatus(419);
        $withCsrf = $fields + ['_token' => session()->token()];
        $this->post($url, $withCsrf)->assertStatus(503)->assertJson(['confirmed' => false]);

        // Install only in the disposable rehearsal; the app is never the function owner.
        $this->owner->unprepared(<<<'SQL'
CREATE ROLE li_confirmation_fixture NOLOGIN NOSUPERUSER NOBYPASSRLS;
GRANT USAGE ON SCHEMA lab_registration TO li_confirmation_fixture;
GRANT SELECT (application_id), UPDATE (application_id)
    ON lab_registration.approval_cases TO li_confirmation_fixture;
GRANT SELECT, UPDATE (confirmed_at, digest)
    ON lab_registration.initial_email_challenges TO li_confirmation_fixture;
GRANT SELECT, INSERT ON lab_registration.review_evidence TO li_confirmation_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    OWNER TO li_confirmation_fixture;
ALTER FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    SECURITY DEFINER;
GRANT EXECUTE ON FUNCTION lab_registration.confirm_initial_email(lab_registration.ref, lab_registration.ref, text)
    TO li_app;
SQL);
        $acl = DB::selectOne("SELECT has_table_privilege(current_user, 'lab_registration.initial_email_challenges', 'SELECT') AS challenges,
            has_table_privilege(current_user, 'lab_registration.initial_email_recipients', 'SELECT') AS recipients");
        self::assertFalse($acl->challenges);
        self::assertFalse($acl->recipients);
        $this->post($url, array_replace($withCsrf, ['proof' => str_repeat('0', 64)]))
            ->assertUnprocessable()->assertJson(['confirmed' => false]);
        $this->post($url, $withCsrf)->assertOk()->assertJson(['confirmed' => true]);
        $this->post($url, $withCsrf)->assertUnprocessable()->assertJson(['confirmed' => false]);
        $evidence = $this->owner->table('lab_registration.review_evidence')->where('application_id', $case);
        self::assertSame(1, $evidence->count());
        $row = $evidence->first();
        self::assertSame($challenge, $row->email_verification_ref);
        self::assertSame('unchecked', $row->duplicate_state);
        self::assertNull($row->reviewer_id);
        self::assertFalse($this->owner->table('lab_registration.approval_decisions')->where('application_id', $case)->exists());

        return $case;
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

    private function mfa(string $secret, ?int $step = null): void
    {
        $totp = new Google2FA;
        $code = $step === null ? $totp->getCurrentOtp($secret) : $totp->oathTotp($secret, $step);
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $code],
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
