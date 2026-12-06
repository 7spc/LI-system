<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Domain\Registration\InitialEmailConfirmation;
use App\Domain\Registration\InitialEmailIssuance;
use App\Domain\Registration\SyntheticInitialEmailDelivery;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Stage4ReviewEvidenceTest extends TestCase
{
    private const EVIDENCE = 'lab_registration.review_evidence';

    private const SUMMARY = 'lab_registration.current_review_evidence';

    private Connection $owner;

    private array $location;

    private array $otherLocation;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('testing', $this->app->environment());
        self::assertSame('li_test', DB::connection()->getDatabaseName());
        self::assertSame('li_app', DB::selectOne('SELECT current_user AS role')->role);
        $owner = config('database.connections.pgsql');
        self::assertSame('127.0.0.1', $owner['host']);
        $owner['username'] = getenv('TEST_OWNER_USERNAME');
        $owner['password'] = getenv('TEST_OWNER_PASSWORD');
        self::assertSame('fixture_admin', $owner['username']);
        config(['database.connections.review_owner' => $owner, 'database.connections.review_racer' => $owner]);
        $this->owner = DB::connection('review_owner');
        $this->owner->table('countries')->insertOrIgnore([
            'id' => 'ZZ', 'name_ar' => 'Synthetic', 'name_en' => 'Synthetic',
            'source_ref' => 'test-only',
        ]);
        $this->location = $this->seedLocation();
        $this->otherLocation = $this->seedLocation();
    }

    public function test_email_is_not_review_and_current_revision_never_falls_back(): void
    {
        $case = $this->caseId();
        $snapshot = $this->submission($case);
        $complete = $this->complete($snapshot, 2);
        $this->denied('23514', fn () => $this->append(array_replace($complete, ['revision' => 1])));
        $this->denied('23502', fn () => $this->append(array_replace($snapshot, ['email_verification_ref' => null])));
        $this->append(array_replace($snapshot, ['recorded_at' => '2001-01-01 00:00:00+00']));
        self::assertFalse($this->summary($case)->evidence_complete);
        self::assertGreaterThan(strtotime('2001-01-01 UTC'), strtotime($this->owner->table(self::EVIDENCE)
            ->where('application_id', $case)->value('recorded_at')));

        $this->denied('23514', fn () => $this->append(array_replace($complete, ['reviewer_id' => null])));
        $this->denied('23514', fn () => $this->append(array_replace($complete, ['duplicate_check_ref' => null])));
        $this->denied('23514', fn () => $this->append(array_replace($complete, ['licence_check_ref' => $complete['email_verification_ref']])));
        $this->denied('23514', fn () => $this->append(array_replace($complete, ['authority_check_ref' => $complete['licence_check_ref']])));
        $this->append(array_replace($complete, ['authority_check_ref' => null]));
        self::assertFalse($this->summary($case)->evidence_complete);
        $complete['revision'] = 3;
        $this->append($complete);
        $current = $this->summary($case);
        self::assertTrue($current->evidence_complete);
        self::assertSame(3, $current->revision);
        self::assertObjectNotHasProperty('email_verification_ref', $current);
        self::assertObjectNotHasProperty('licence_check_ref', $current);
        self::assertFalse($this->owner->table('lab_registration.approval_decisions')->where('application_id', $case)->exists());

        $this->denied('23514', fn () => $this->append(array_replace($complete, $this->otherLocation, ['revision' => 4])));
        $this->denied('23514', fn () => $this->append(array_replace($complete, ['revision' => 4, 'email_verification_ref' => $this->id()])));
        $amended = array_replace($snapshot, $this->otherLocation, ['revision' => 4]);
        $this->append($amended);
        self::assertFalse($this->summary($case)->evidence_complete);
        self::assertSame(4, $this->summary($case)->revision);
        $this->append(array_replace($amended, ['revision' => 5, 'state' => 'withdrawn']));
        $this->denied('23514', fn () => $this->append(array_replace($amended, ['revision' => 6])));
        self::assertSame('withdrawn', $this->summary($case)->state);
        self::assertFalse($this->summary($case)->evidence_complete);
    }

    public function test_matching_hold_requires_reconciliation_and_history_is_private(): void
    {
        $case = $this->caseId();
        $submitted = $this->submission($case);
        $this->denied('23503', fn () => $this->append(array_replace($submitted, ['application_id' => $this->id()])));
        $this->denied('23503', fn () => $this->append(array_replace($submitted, ['governorate_id' => $this->otherLocation['governorate_id']])));
        $this->denied('23503', fn () => $this->append(array_replace($submitted, ['subdistrict_id' => $this->otherLocation['subdistrict_id']])));
        $this->append($submitted);
        $this->append(array_replace($this->complete($submitted, 2), ['duplicate_state' => 'held']));
        self::assertSame('held', $this->summary($case)->duplicate_state);
        self::assertFalse($this->summary($case)->evidence_complete);
        $this->denied('23514', fn () => $this->append($this->complete($submitted, 3)));
        $this->denied('23514', fn () => $this->append(array_replace($submitted, ['revision' => 3])));
        $this->denied('23514', fn () => $this->owner->table(self::EVIDENCE)->where('application_id', $case)->update(['revision' => 8]));
        $this->denied('23514', fn () => $this->owner->table(self::EVIDENCE)->where('application_id', $case)->delete());
        $this->denied('0A000', fn () => $this->owner->statement('TRUNCATE lab_registration.review_evidence'));
        $this->owner->beginTransaction();
        try {
            $this->denied('23514', fn () => $this->owner->statement(
                'TRUNCATE lab_registration.review_evidence, lab_registration.approval_decisions'
            ));
        } finally {
            $this->owner->rollBack();
        }

        $this->denied('42501', fn () => DB::table(self::SUMMARY)->first());
        $this->denied('42501', fn () => DB::table(self::EVIDENCE)->first());
        $this->denied('42501', fn () => DB::table(self::EVIDENCE)->insert($submitted));
        self::assertSame(2, $this->owner->table(self::EVIDENCE)->where('application_id', $case)->count());
    }

    public function test_competing_evidence_append_waits_and_rollback_keeps_prior_revision(): void
    {
        $case = $this->caseId();
        $initial = $this->submission($case);
        $this->append($initial);
        $candidate = $this->complete($initial, 2);
        $racer = DB::connection('review_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            $this->append($candidate);
            self::assertFalse($racer->table(self::SUMMARY)->where('application_id', $case)->value('evidence_complete'));
            $this->denied('55P03', fn () => $racer->table(self::EVIDENCE)->insert($candidate));
        } finally {
            $this->owner->rollBack();
        }
        self::assertFalse($this->summary($case)->evidence_complete);
        $racer->table(self::EVIDENCE)->insert($candidate);
        self::assertTrue($this->summary($case)->evidence_complete);
        $this->denied('23514', fn () => $this->append($candidate));
        self::assertSame(2, $this->owner->table(self::EVIDENCE)->where('application_id', $case)->count());
    }

    public function test_approval_requires_latest_complete_evidence_and_is_not_revived_by_later_changes(): void
    {
        $case = $this->caseId();
        $initial = $this->submission($case);
        $approved = $this->decision($case, 1, 2);
        $this->denied('23514', fn () => $this->writeDecision($approved));
        $this->append($initial);
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 1, 1)));

        $other = $this->caseId();
        $otherInitial = $this->submission($other);
        $this->append($otherInitial);
        $this->append($this->complete($otherInitial, 2));
        $this->denied('23514', fn () => $this->writeDecision($approved));
        $complete = $this->complete($initial, 2);
        $this->append($complete);
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 1, null)));
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 1, 3)));
        $this->writeDecision($approved);
        self::assertSame(2, $this->reviewed($case)->evidence_revision);
        self::assertSame(1, $this->reviewed($case)->approval_revision);
        self::assertSame('gold', $this->reviewed($case)->tier);
        $this->denied('42501', fn () => DB::table('lab_registration.current_reviewed_approvals')->first());

        $changed = array_replace($initial, $this->otherLocation, ['revision' => 3]);
        $this->append($changed);
        self::assertNull($this->reviewed($case));
        $this->append($this->complete($changed, 4));
        self::assertNull($this->reviewed($case));
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 2, 4, 'invalidated')));
        $this->writeDecision($this->decision($case, 2, null, 'invalidated'));
        self::assertSame(2, $this->owner->table('lab_registration.current_decisions')
            ->where('application_id', $case)->value('evidence_revision'));
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 3, 2)));
        $this->writeDecision($this->decision($case, 3, 4));
        self::assertSame(4, $this->reviewed($case)->evidence_revision);

        $this->append(array_replace($changed, ['revision' => 5, 'state' => 'withdrawn']));
        self::assertNull($this->reviewed($case));
        $this->writeDecision($this->decision($case, 4, null, 'invalidated'));
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 5, 5)));
        self::assertSame(4, $this->owner->table('lab_registration.approval_decisions')
            ->where('application_id', $case)->count());
    }

    public function test_approval_waits_for_pending_evidence_and_rechecks_committed_result(): void
    {
        $case = $this->caseId();
        $initial = $this->submission($case);
        $this->append($initial);
        $complete = $this->complete($initial, 2);
        $this->append($complete);
        $decision = $this->decision($case, 1, 2);
        $racer = DB::connection('review_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            $this->append(array_replace($complete, ['revision' => 3, 'duplicate_state' => 'held']));
            $this->denied('55P03', fn () => $racer->table('lab_registration.approval_decisions')->insert($decision));
            $this->owner->commit();
        } finally {
            if ($this->owner->transactionLevel() > 0) {
                $this->owner->rollBack();
            }
        }
        $this->denied('23514', fn () => $racer->table('lab_registration.approval_decisions')->insert($decision));
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 1, 3)));
        self::assertNull($this->reviewed($case));
        $racer->beginTransaction();
        try {
            $racer->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->denied('25000', fn () => $racer->table('lab_registration.approval_decisions')->insert($decision));
        } finally {
            $racer->rollBack();
        }
    }

    public function test_initial_email_confirmation_writes_one_incomplete_review_and_never_approves(): void
    {
        $case = $this->caseId();
        $other = $this->caseId();
        $id = $this->id();
        $token = bin2hex(random_bytes(32));
        $service = new InitialEmailConfirmation;
        $this->storeChallenge($case, $id, $token);
        self::assertNull($this->owner->table(self::SUMMARY)->where('application_id', $case)->first());
        self::assertFalse($service->confirm($this->owner, $other, $id, $token));
        self::assertFalse($service->confirm($this->owner, $case, $this->id(), $token));
        self::assertFalse($service->confirm($this->owner, $case, $id, bin2hex(random_bytes(32))));
        self::assertFalse($service->confirm($this->owner, $case, $id, 'bad'));
        $this->denied('42501', fn () => $service->confirm(DB::connection(), $case, $id, $token));

        $this->owner->beginTransaction();
        try {
            self::assertTrue($service->confirm($this->owner, $case, $id, $token));
            self::assertNotNull($this->owner->table(self::SUMMARY)->where('application_id', $case)->first());
        } finally {
            $this->owner->rollBack();
        }
        self::assertNull($this->owner->table(self::SUMMARY)->where('application_id', $case)->first());
        self::assertTrue($service->confirm($this->owner, $case, $id, $token));
        self::assertFalse($service->confirm($this->owner, $case, $id, $token));
        $proof = $this->owner->table('lab_registration.initial_email_challenges')->where('application_id', $case)->first();
        self::assertNull($proof->digest);
        self::assertNotNull($proof->confirmed_at);
        $evidence = $this->owner->table(self::EVIDENCE)->where('application_id', $case)->first();
        self::assertSame($id, $evidence->email_verification_ref);
        self::assertSame($this->location['subdistrict_id'], $evidence->subdistrict_id);
        self::assertFalse($this->summary($case)->evidence_complete);
        $this->denied('23514', fn () => $this->writeDecision($this->decision($case, 1, 1)));
        self::assertNull($this->reviewed($case));
    }

    public function test_expired_email_confirmation_never_enters_review(): void
    {
        $case = $this->caseId();
        $id = $this->id();
        $token = bin2hex(random_bytes(32));
        $this->storeChallenge($case, $id, $token, true);
        self::assertFalse((new InitialEmailConfirmation)->confirm($this->owner, $case, $id, $token));
        self::assertFalse($this->owner->table(self::EVIDENCE)->where('application_id', $case)->exists());
    }

    public function test_intake_addresses_are_immutable_and_proofs_are_bound_to_the_intended_case(): void
    {
        $issuer = $this->app->make(InitialEmailIssuance::class);
        $case = $this->caseId();
        $other = $this->caseId();
        $email = 'laboratory-1@example.test';
        $params = array_values($this->location);
        self::assertNull($issuer->issue($this->owner, $case));
        self::assertFalse($issuer->reserveSyntheticRecipient($this->owner, $case, 'outside@example.org', ...$params));
        self::assertFalse($issuer->reserveSyntheticRecipient($this->owner, $this->id(), $email, ...$params));
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $case, $email, ...$params));
        self::assertFalse($issuer->reserveSyntheticRecipient($this->owner, $case, 'changed@example.test', ...array_values($this->otherLocation)));
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $other, 'laboratory-2@example.test', ...$params));
        $contacts = 'lab_registration.initial_email_recipients';
        $original = $this->owner->table($contacts)->where('application_id', $case)->value('encrypted_recipient');
        self::assertStringNotContainsString($email, $original);
        $this->owner->table($contacts)->where('application_id', $other)->update(['encrypted_recipient' => $original]);
        self::assertNull($issuer->issue($this->owner, $other));
        $this->denied('42501', fn () => $issuer->issue(DB::connection(), $case));
        $this->denied('42501', fn () => DB::table($contacts)->first());

        $id = $issuer->issue($this->owner, $case);
        self::assertNotNull($id);
        $proof = $this->issuedProof($case);
        $envelope = json_decode(Crypt::decryptString($proof->sealed_delivery), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame(['initial-email-delivery:v1', $case, $id, $email], array_slice($envelope, 0, 4));
        self::assertSame(hash('sha256', $envelope[4]), $proof->digest);
        self::assertSame(1, $proof->issuance_count);
        self::assertNull($issuer->issue($this->owner, $case));
        self::assertFalse($this->owner->table(self::EVIDENCE)->where('application_id', $case)->exists());
        self::assertTrue((new InitialEmailConfirmation)->confirm($this->owner, $case, $id, $envelope[4]));
        self::assertNull($this->issuedProof($case)->sealed_delivery);
        self::assertNull($issuer->issue($this->owner, $case));
        self::assertFalse($this->summary($case)->evidence_complete);
    }

    public function test_pending_issuance_rolls_back_and_replacement_obeys_case_lock_and_budget(): void
    {
        $issuer = $this->app->make(InitialEmailIssuance::class);
        $case = $this->caseId();
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $case, 'operator@example.test', ...array_values($this->location)));
        $racer = DB::connection('review_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $this->owner->beginTransaction();
        try {
            self::assertNotNull($issuer->issue($this->owner, $case));
            $this->denied('55P03', fn () => $issuer->issue($racer, $case));
        } finally {
            $this->owner->rollBack();
        }
        self::assertNull($this->owner->table('lab_registration.initial_email_challenges')->where('application_id', $case)->first());

        $first = $issuer->issue($racer, $case);
        self::assertNotNull($first);
        $expired = json_decode(Crypt::decryptString($this->issuedProof($case)->sealed_delivery), true, 8, JSON_THROW_ON_ERROR);
        $this->expireSyntheticChallenge($case);
        $second = $issuer->issue($this->owner, $case);
        self::assertNotNull($second);
        self::assertNotSame($first, $second);
        self::assertFalse((new InitialEmailConfirmation)->confirm($this->owner, $case, $first, $expired[4]));
        $this->expireSyntheticChallenge($case);
        self::assertNotNull($issuer->issue($this->owner, $case));
        $this->expireSyntheticChallenge($case);
        self::assertNull($issuer->issue($this->owner, $case));
        self::assertSame(3, $this->issuedProof($case)->issuance_count);
    }

    public function test_array_delivery_captures_one_exact_recipient_and_confirms_the_issued_link(): void
    {
        $issuer = $this->app->make(InitialEmailIssuance::class);
        $delivery = $this->app->make(SyntheticInitialEmailDelivery::class);
        $mailbox = new ArrayTransport;
        $case = $this->caseId();
        $recipient = 'lab-capture@example.test';
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $case, $recipient, ...array_values($this->location)));
        $id = $issuer->issue($this->owner, $case);
        $this->denied('42501', fn () => $delivery->deliver(DB::connection(), $case, $mailbox));
        self::assertSame('captured', $delivery->deliver($this->owner, $case, $mailbox));
        self::assertSame('skipped', $delivery->deliver(DB::connection('review_racer'), $case, $mailbox));
        self::assertCount(1, $mailbox->messages());
        $message = $mailbox->messages()->sole()->getOriginalMessage();
        self::assertSame($recipient, $message->getTo()[0]->getAddress());
        self::assertSame($id, $message->getHeaders()->get('X-LI-Delivery-Reference')->getBodyAsString());
        self::assertStringContainsString('https://registration.example.test/confirm#', $message->getTextBody());
        parse_str(explode('#', $message->getTextBody(), 2)[1], $link);
        self::assertSame($case, $link['case']);
        self::assertSame($id, $link['challenge']);
        $proof = $this->issuedProof($case);
        self::assertNull($proof->sealed_delivery);
        self::assertNotNull($proof->delivery_recorded_at);
        self::assertNull($this->owner->table(self::SUMMARY)->where('application_id', $case)->first());
        self::assertTrue((new InitialEmailConfirmation)->confirm($this->owner, $link['case'], $link['challenge'], $link['proof']));
        self::assertFalse((new InitialEmailConfirmation)->confirm($this->owner, $link['case'], $link['challenge'], $link['proof']));
        self::assertFalse($this->summary($case)->evidence_complete);
    }

    public function test_corrupted_delivery_is_held_and_expired_delivery_is_skipped(): void
    {
        $issuer = $this->app->make(InitialEmailIssuance::class);
        $delivery = $this->app->make(SyntheticInitialEmailDelivery::class);
        $mailbox = new ArrayTransport;
        $case = $this->caseId();
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $case, 'corrupt@example.test', ...array_values($this->location)));
        self::assertNotNull($issuer->issue($this->owner, $case));
        $this->owner->table('lab_registration.initial_email_challenges')->where('application_id', $case)
            ->update(['sealed_delivery' => 'not-an-envelope']);
        self::assertSame('held', $delivery->deliver($this->owner, $case, $mailbox));
        self::assertNotNull($this->issuedProof($case)->delivery_started_at);
        self::assertNull($this->issuedProof($case)->delivery_recorded_at);
        self::assertSame('skipped', $delivery->deliver($this->owner, $case, $mailbox));
        $this->expireSyntheticChallenge($case);
        self::assertNotNull($issuer->issue($this->owner, $case));
        $this->expireSyntheticChallenge($case);
        self::assertSame('skipped', $delivery->deliver($this->owner, $case, $mailbox));
        self::assertCount(0, $mailbox->messages());
    }

    public function test_failed_capture_acknowledgement_does_not_send_again(): void
    {
        $issuer = $this->app->make(InitialEmailIssuance::class);
        $delivery = $this->app->make(SyntheticInitialEmailDelivery::class);
        $mailbox = new ArrayTransport;
        $case = $this->caseId();
        self::assertTrue($issuer->reserveSyntheticRecipient($this->owner, $case, 'hold@example.test', ...array_values($this->location)));
        self::assertNotNull($issuer->issue($this->owner, $case));
        // Deliberately fail only the post-capture write in this disposable DB.
        $this->owner->unprepared(<<<'SQL'
            ALTER TABLE lab_registration.initial_email_challenges ADD CONSTRAINT fixture_fail_capture_ack
                CHECK (delivery_recorded_at IS NULL) NOT VALID
            SQL);
        try {
            self::assertSame('held', $delivery->deliver($this->owner, $case, $mailbox));
        } finally {
            $this->owner->unprepared(
                'ALTER TABLE lab_registration.initial_email_challenges DROP CONSTRAINT fixture_fail_capture_ack'
            );
        }

        self::assertCount(1, $mailbox->messages());
        self::assertNotNull($this->issuedProof($case)->delivery_started_at);
        self::assertNull($this->issuedProof($case)->delivery_recorded_at);
        self::assertSame('skipped', $delivery->deliver(DB::connection('review_racer'), $case, $mailbox));
        self::assertCount(1, $mailbox->messages());
    }

    private function issuedProof(string $case): object
    {
        $proof = $this->owner->table('lab_registration.initial_email_challenges')->where('application_id', $case)->first();
        self::assertNotNull($proof);

        return $proof;
    }

    private function expireSyntheticChallenge(string $case): void
    {
        $this->owner->table('lab_registration.initial_email_challenges')->where('application_id', $case)->update([
            'issued_at' => now()->subMinutes(40),
            'expires_at' => now()->subMinutes(20),
        ]);
    }

    private function storeChallenge(string $case, string $id, string $token, bool $expired = false): void
    {
        $this->owner->table('lab_registration.initial_email_challenges')->insert($this->location + [
            'application_id' => $case, 'challenge_id' => $id, 'digest' => hash('sha256', $token),
            'issued_at' => now()->subMinutes(10), 'expires_at' => $expired ? now()->subMinute() : now()->addMinutes(10),
        ]);
    }

    private function decision(string $case, int $revision, ?int $evidence, string $event = 'approved'): array
    {
        return [
            'application_id' => $case, 'revision' => $revision, 'event' => $event,
            'operation_id' => $this->id(), 'reviewer_id' => $this->id(), 'evidence_revision' => $evidence,
            'tier' => $event === 'approved' ? 'gold' : null,
            'term' => $event === 'approved' ? 'yearly' : null,
        ];
    }

    private function writeDecision(array $decision): void
    {
        $this->owner->table('lab_registration.approval_decisions')->insert($decision);
    }

    private function reviewed(string $case): ?object
    {
        return $this->owner->table('lab_registration.current_reviewed_approvals')->where('application_id', $case)->first();
    }

    private function seedLocation(): array
    {
        $gov = $this->id();
        $district = $this->id();
        $subdistrict = $this->id();
        $labels = ['name_ar' => 'Synthetic', 'name_en' => 'Synthetic', 'source_ref' => 'test-only'];
        $this->owner->table('governorates')->insert($labels + ['id' => $gov, 'code' => $gov, 'country_id' => 'ZZ']);
        $this->owner->table('districts')->insert($labels + ['id' => $district, 'code' => $district, 'governorate_id' => $gov]);
        $this->owner->table('subdistricts')->insert($labels + ['id' => $subdistrict, 'code' => $subdistrict, 'district_id' => $district]);

        return ['governorate_id' => $gov, 'district_id' => $district, 'subdistrict_id' => $subdistrict];
    }

    private function caseId(): string
    {
        $case = $this->id();
        $this->owner->table('lab_registration.approval_cases')->insert([
            'application_id' => $case, 'target_organization_id' => $this->id(),
        ]);

        return $case;
    }

    private function submission(string $case): array
    {
        return $this->location + [
            'application_id' => $case, 'revision' => 1, 'state' => 'submitted',
            'email_verification_ref' => $this->id(), 'duplicate_state' => 'unchecked',
        ];
    }

    private function complete(array $snapshot, int $revision): array
    {
        return array_replace($snapshot, [
            'revision' => $revision, 'reviewer_id' => $this->id(),
            'licence_check_ref' => $this->id(), 'authority_check_ref' => $this->id(),
            'duplicate_state' => 'clear', 'duplicate_check_ref' => $this->id(),
        ]);
    }

    private function append(array $snapshot): void
    {
        $this->owner->table(self::EVIDENCE)->insert($snapshot);
    }

    private function summary(string $case): object
    {
        $row = $this->owner->table(self::SUMMARY)->where('application_id', $case)->first();
        self::assertNotNull($row);

        return $row;
    }

    private function id(): string
    {
        return (string) Str::ulid();
    }

    private function denied(string $state, callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected SQLSTATE '.$state);
        } catch (QueryException $exception) {
            self::assertSame($state, (string) $exception->getCode(), $exception->getMessage());
        }
    }
}
