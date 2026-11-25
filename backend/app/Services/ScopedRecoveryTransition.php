<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\ScopedRecoveryPilot;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Synthetic transition rehearsal only. Call with all recovery HTTP and worker
 * processes stopped. Never provision owner credentials to deployed services.
 */
final class ScopedRecoveryTransition
{
    public function invalidate(string $direction): void
    {
        if (! ScopedRecoveryPilot::enabled()
            || config('foundation.scoped_recovery_transition_test_enabled') !== true
            || DB::connection()->getDatabaseName() !== 'li_test'
            || ! in_array($direction, ['cutover', 'rollback'], true)) {
            throw new LogicException('Synthetic recovery transition is not authorized.');
        }

        DB::transaction(function () use ($direction): void {
            // Bound lock acquisition. This rehearsal intentionally fails rather
            // than waiting indefinitely for an active recovery transaction.
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::statement("SET LOCAL statement_timeout = '5s'");
            DB::statement('LOCK TABLE recovery_requests, password_reset_tokens, scoped_recovery_requests, scoped_recovery_tokens IN ACCESS EXCLUSIVE MODE');
            // Both directions invalidate both sets: no earlier credential or
            // delayed queued request may survive a rehearsed mode change.
            DB::table('recovery_requests')->delete();
            DB::table('password_reset_tokens')->delete();
            DB::table('scoped_recovery_requests')->delete();
            DB::table('scoped_recovery_tokens')->delete();
            Audit::record('identity.recovery_test_'.$direction);
        });
    }
}
