<?php

declare(strict_types=1);

namespace App\Domain\Iam;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class WebLoginRealm
{
    public const ORGANIZATION = 'organization';
    public const PLATFORM = 'platform';

    public static function enabled(): bool
    {
        return config('foundation.web_realm_separation_enabled') === true;
    }

    /**
     * Read the authoritative mode generation from the write connection.
     * Never accept a stale read replica or a local switch alone as cutover authority.
     */
    public static function currentEpoch(): string
    {
        try {
            $state = DB::table('web_login_mode_state')->useWritePdo()->where('id', 1)->first(['mode', 'epoch']);
        } catch (QueryException) {
            abort(503, 'Sign-in is temporarily unavailable.');
        }

        $mode = self::enabled() ? 'separated' : 'legacy';
        abort_unless($state !== null && $state->mode === $mode, 503, 'Sign-in is temporarily unavailable.');
        $value = $state->epoch;
        abort_unless((is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,18}$/D', (string) $value) === 1,
            503, 'Sign-in is temporarily unavailable.');

        return (string) $value;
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
