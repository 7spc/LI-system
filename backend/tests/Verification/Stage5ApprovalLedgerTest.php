<?php

declare(strict_types=1);

namespace Tests\Verification;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Stage5ApprovalLedgerTest extends TestCase
{
    private const CASES = 'lab_registration.approval_cases';

    private const DECISIONS = 'lab_registration.approval_decisions';

    private Connection $owner;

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
        config(['database.connections.ledger_owner' => $owner, 'database.connections.ledger_racer' => $owner]);
        $this->owner = DB::connection('ledger_owner');
    }

    public function test_case_is_bound_and_unavailable_to_web_runtime(): void
    {
        $case = $this->id();
        $target = $this->id();
        $manager = $this->id();
        $first = $this->id();

        $this->storeCase($case, $target, $manager, $first);
        $bound = $this->owner->table(self::CASES)->where('application_id', $case)->first();
        self::assertNotNull($bound);
        self::assertSame($manager, $bound->existing_manager_id);
        self::assertSame($first, $bound->first_organization_id);
        self::assertSame($target, $bound->target_organization_id);
        $this->denied('23505', fn () => $this->storeCase($this->id(), $target));
        $this->denied('23514', fn () => $this->storeCase($this->id(), $this->id(), $manager));
        $this->denied('23514', fn () => $this->storeCase($this->id(), $first, $manager, $first));
        $this->denied('23514', fn () => $this->storeCase('not-a-reference', $this->id()));
        $this->denied('23514', fn () => $this->owner->table(self::CASES)->where('application_id', $case)->delete());
        $this->denied('23514', fn () => $this->owner->table(self::CASES)
            ->where('application_id', $case)->update(['existing_manager_id' => $this->id()]));
        $this->denied('42501', fn () => DB::table(self::CASES)->where('application_id', $case)->first());
        $this->denied('42501', fn () => DB::table(self::DECISIONS)->insert($this->decision($case)));
    }

    public function test_current_decision_is_versioned_and_audited_without_activation(): void
    {
        $case = $this->id();
        $target = $this->id();
        $this->storeCase($case, $target);
        $this->storeCompleteEvidence($case);
        $initial = $this->decision($case);
        $this->denied('23503', fn () => $this->append($this->decision($this->id())));
        $this->denied('23514', fn () => $this->append($this->decision($case, 2)));
        $this->denied('23514', fn () => $this->append($this->decision($case, 1, 'invalidated')));
        $this->denied('23502', fn () => $this->append(array_replace($initial, ['reviewer_id' => null])));
        $this->denied('23514', fn () => $this->append(array_replace($initial, ['tier' => null])));
        $this->denied('23514', fn () => $this->append(array_replace($initial, ['term' => 'weekly'])));
        self::assertSame(0, $this->rows($case));
        $this->append(array_replace($initial, ['decided_at' => '2001-01-01 00:00:00+00']));
        $approved = $this->current($case);
        self::assertSame('gold', $approved->tier);
        self::assertSame('yearly', $approved->term);
        self::assertSame($initial['reviewer_id'], $approved->reviewer_id);
        self::assertSame($initial['operation_id'], $approved->operation_id);
        self::assertGreaterThan(strtotime('2001-01-01 UTC'), strtotime($approved->decided_at));
        self::assertSame(1, $this->rows($case));

        $this->denied('23514', fn () => $this->append($initial));
        $this->denied('23514', fn () => $this->append($this->decision($case, 2)));
        $this->denied('23514', fn () => $this->owner->table(self::DECISIONS)
            ->where('application_id', $case)->update(['tier' => 'silver']));
        $this->denied('23514', fn () => $this->owner->table(self::DECISIONS)->where('application_id', $case)->delete());
        $this->denied('0A000', fn () => $this->owner->statement('TRUNCATE lab_registration.manager_activation_receipts'));
        $this->denied('23514', fn () => $this->owner->statement('TRUNCATE lab_registration.laboratory_renewals'));
        $this->denied('42501', fn () => DB::table('lab_registration.laboratory_renewals')->first());
        $this->denied('23514', fn () => $this->owner->statement('TRUNCATE lab_registration.approval_decisions, lab_registration.manager_setup_tickets, lab_registration.new_manager_setup_receipts, lab_registration.new_manager_enrollment_drafts, lab_registration.manager_activation_receipts, lab_registration.laboratory_renewals'));
        $this->denied('42501', fn () => DB::table(self::DECISIONS)->where('application_id', $case)->first());

        $invalidation = $this->decision($case, 2, 'invalidated');
        $this->owner->beginTransaction();
        try {
            $this->append($invalidation);
            self::assertSame('invalidated', $this->current($case)->event);
        } finally {
            $this->owner->rollBack();
        }
        self::assertSame('approved', $this->current($case)->event);
        $this->append($invalidation);
        self::assertSame('invalidated', $this->current($case)->event);
        $this->denied('42501', fn () => DB::table('lab_registration.current_decisions')->first());
        self::assertNull($this->current($case)->tier);
        $reapproval = array_replace($this->decision($case, 3), ['tier' => 'silver', 'term' => 'monthly']);
        $this->append($reapproval);
        self::assertSame(3, $this->rows($case));
        self::assertSame('silver', $this->current($case)->tier);
        self::assertSame('gold', $this->owner->table(self::DECISIONS)->where('application_id', $case)
            ->where('revision', 1)->value('tier'));
        $other = $this->id();
        $this->storeCase($other, $this->id());
        $this->storeCompleteEvidence($other);
        $this->denied('23505', fn () => $this->append(array_replace($initial, ['application_id' => $other])));
        self::assertSame(0, $this->rows($other));
        self::assertFalse($this->owner->table('organizations')->where('id', $target)->exists());
    }

    public function test_overlapping_writers_serialize_per_case(): void
    {
        $case = $this->id();
        $other = $this->id();
        $this->storeCase($case, $this->id());
        $this->storeCase($other, $this->id());
        $this->storeCompleteEvidence($case);
        $this->storeCompleteEvidence($other);
        $racer = DB::connection('ledger_racer');
        $racer->statement("SET lock_timeout = '350ms'");
        $competing = $this->decision($case);

        $this->owner->beginTransaction();
        try {
            $this->append($this->decision($case));
            // A different case does not wait for the first case's row lock.
            $racer->table(self::DECISIONS)->insert($this->decision($other));
            $this->denied('55P03', fn () => $racer->table(self::DECISIONS)->insert($competing));
            $this->owner->commit();
        } finally {
            if ($this->owner->transactionLevel() > 0) {
                $this->owner->rollBack();
            }
        }

        $this->denied('23514', fn () => $racer->table(self::DECISIONS)->insert($competing));
        self::assertSame(1, $this->rows($case));
        self::assertSame(1, $this->rows($other));
    }

    private function id(): string
    {
        return (string) Str::ulid();
    }

    private function storeCase(string $case, string $target, ?string $manager = null, ?string $first = null): void
    {
        $this->owner->table(self::CASES)->insert([
            'application_id' => $case, 'target_organization_id' => $target,
            'existing_manager_id' => $manager, 'first_organization_id' => $first,
        ]);
    }

    private function storeCompleteEvidence(string $case): void
    {
        $gov = $this->id();
        $district = $this->id();
        $subdistrict = $this->id();
        $labels = ['name_ar' => 'Synthetic', 'name_en' => 'Synthetic', 'source_ref' => 'test-only'];
        $this->owner->table('countries')->insertOrIgnore($labels + ['id' => 'ZZ']);
        $this->owner->table('governorates')->insert($labels + ['id' => $gov, 'code' => $gov, 'country_id' => 'ZZ']);
        $this->owner->table('districts')->insert($labels + ['id' => $district, 'code' => $district, 'governorate_id' => $gov]);
        $this->owner->table('subdistricts')->insert($labels + ['id' => $subdistrict, 'code' => $subdistrict, 'district_id' => $district]);

        $revision = [
            'application_id' => $case, 'revision' => 1, 'state' => 'submitted', 'governorate_id' => $gov,
            'district_id' => $district, 'subdistrict_id' => $subdistrict,
            'email_verification_ref' => $this->id(), 'duplicate_state' => 'unchecked',
        ];
        $this->owner->table('lab_registration.review_evidence')->insert($revision);
        $this->owner->table('lab_registration.review_evidence')->insert(array_replace($revision, [
            'revision' => 2, 'reviewer_id' => $this->id(), 'licence_check_ref' => $this->id(),
            'authority_check_ref' => $this->id(), 'duplicate_state' => 'clear', 'duplicate_check_ref' => $this->id(),
        ]));
    }

    /** @return array<string, string|int|null> */
    private function decision(string $case, int $revision = 1, string $event = 'approved'): array
    {
        return [
            'application_id' => $case, 'revision' => $revision, 'event' => $event,
            'operation_id' => $this->id(), 'reviewer_id' => $this->id(),
            'tier' => $event === 'approved' ? 'gold' : null,
            'term' => $event === 'approved' ? 'yearly' : null,
            'evidence_revision' => $event === 'approved' ? 2 : null,
        ];
    }

    /** @param array<string, string|int|null> $decision */
    private function append(array $decision): void
    {
        $this->owner->table(self::DECISIONS)->insert($decision);
    }

    private function rows(string $case): int
    {
        return $this->owner->table(self::DECISIONS)->where('application_id', $case)->count();
    }

    private function current(string $case): object
    {
        $decision = $this->owner->table('lab_registration.current_decisions')->where('application_id', $case)->first();
        self::assertNotNull($decision);

        return $decision;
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
