<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class IdentityLock
{
    public static function check(User $actor): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Identity revalidation requires a transaction.');
        }
        // Identity -> organization -> membership/role is the consistent lock order.
        // A reset/revocation committed first is denied; one that starts later waits
        // until this already-authorized operation commits.
        $current = User::whereKey($actor->id)->sharedLock()->first();
        abort_unless($current && $current->status === 'active' && (int) $current->security_version === (int) $actor->security_version, 401, 'Authentication required.');
    }
}
