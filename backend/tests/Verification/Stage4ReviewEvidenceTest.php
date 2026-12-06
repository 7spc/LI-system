<?php

declare(strict_types=1);

namespace Tests\Verification;

use App\Domain\Registration\InitialEmailConfirmation;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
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
