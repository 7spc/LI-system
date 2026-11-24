<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class WebLoginRealm
{
    public const ORGANIZATION = 'organization';
    public const PLATFORM = 'platform';

    public static function enabled(): bool
    {
        return config('foundation.web_realm_separation_enabled') === true;
    }

    public static function allows(User $user, mixed $realm): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        $roles = DB::table('platform_role_assignments')
            ->where('user_id', $user->id)->where('role_key', 'super_admin');

        return match ($realm) {
            self::PLATFORM => $roles->whereNull('revoked_at')->exists(),
            // Retired platform identities do not automatically become tenant identities.
            self::ORGANIZATION => ! $roles->exists(),
            default => false,
        };
    }
}
