<?php

declare(strict_types=1);

namespace App\Domain\Iam;

final class ScopedRecoveryPilot
{
    public static function enabled(): bool
    {
        return app()->environment('testing')
            && config('foundation.scoped_recovery_test_enabled') === true
            && WebLoginRealm::enabled();
    }
}
