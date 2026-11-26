<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\ScopedRecoveryPilot;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Synthetic database-only rehearsal. Expected mode and epoch are trusted
 * process configuration, never request data. Do not run network calls inside
 * the fenced callback. Existing HTTP/worker paths are not wired here yet.
 */
final class RecoveryModeFence
{
    public function __construct(private readonly ScopedRecoveryTransition $transition) {}

    private function requireRehearsal(): void
    {
        if (! ScopedRecoveryPilot::enabled()
            || config('foundation.scoped_recovery_transition_test_enabled') !== true
            || config('foundation.recovery_mode_fence_test_enabled') !== true
            || DB::connection()->getDatabaseName() !== 'li_test') {
            throw new LogicException('Recovery mode rehearsal is not authorized.');
        }
    }

    private function validateMode(string $mode, int $epoch): void
    {
        if (! in_array($mode, ['legacy', 'scoped'], true) || $epoch < 1) {
            throw new LogicException('Invalid recovery mode snapshot.');
        }
    }

    /**
     * Hold a shared mode lock until the database operation commits.
     * Never refresh a stale process snapshot implicitly.
     */
    public function run(string $mode, int $epoch, Closure $operation): mixed
    {
        $this->requireRehearsal();
        $this->validateMode($mode, $epoch);

        return DB::transaction(function () use ($mode, $epoch, $operation): mixed {
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::statement("SET LOCAL statement_timeout = '5s'");
            $state = DB::table('recovery_mode_state')->where('id', 1)->sharedLock()->first();
            if ($state === null || $state->mode !== $mode || (int) $state->epoch !== $epoch) {
                throw new LogicException('Stale recovery mode snapshot.');
            }

            return $operation();
        });
    }

    /**
     * Compare-and-swap transition; invalidate both stores in the same
     * transaction. Only while externally quiesced, including delivery.
     */
    public function switchMode(string $expectedMode, int $expectedEpoch): int
    {
        $this->requireRehearsal();
        $this->validateMode($expectedMode, $expectedEpoch);

        return DB::transaction(function () use ($expectedMode, $expectedEpoch): int {
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::statement("SET LOCAL statement_timeout = '5s'");
            $state = DB::table('recovery_mode_state')->where('id', 1)->lockForUpdate()->first();
            if ($state === null || $state->mode !== $expectedMode || (int) $state->epoch !== $expectedEpoch) {
                throw new LogicException('Stale recovery mode snapshot.');
            }

            $nextMode = $expectedMode === 'legacy' ? 'scoped' : 'legacy';
            $this->transition->invalidate($nextMode === 'scoped' ? 'cutover' : 'rollback');
            DB::table('recovery_mode_state')->where('id', 1)->update([
                'mode' => $nextMode,
                'epoch' => DB::raw('epoch + 1'),
            ]);

            return (int) DB::table('recovery_mode_state')->where('id', 1)->value('epoch');
        });
    }
}
