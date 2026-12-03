<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use LogicException;

/**
 * Internal recovery primitive, not an HTTP/worker entry point.
 * The caller must supply a server-selected realm and apply abuse controls.
 * No runtime grant or production activation is introduced by this class.
 */
final class ScopedRecoveryTokens
{
    public function issue(string $email, string $realm, ?DateTimeInterface $requestDeadline = null): ?string
    {
        $this->requireStaging();
        if (! $this->validRealm($realm)) {
            return null;
        }

        return app(RecoveryModeFence::class)->scopedOperation(function () use ($email, $realm, $requestDeadline): ?string {
            $user = $this->lockedEligibleUser($email, $realm);
            if ($user === null) {
                return null;
            }

            $now = now();
            if ($requestDeadline !== null && $now->gte($requestDeadline)) {
                return null;
            }
            $tokens = DB::table('scoped_recovery_tokens')->where('user_id', $user->id);
            if ((clone $tokens)->where('issued_at', '>', $now->copy()->subMinute())->exists()) {
                return null;
            }

            $token = bin2hex(random_bytes(32));
            $hash = Hash::make($token);
            $now = now();
            if ($requestDeadline !== null && $now->gte($requestDeadline)) {
                return null;
            }
            $tokens->delete();
            DB::table('scoped_recovery_tokens')->insert([
                'user_id' => $user->id,
                'realm' => $realm,
                'security_version' => (int) $user->security_version,
                'recovery_generation' => (int) $user->recovery_generation,
                'token_hash' => $hash,
                'issued_at' => $now,
                'expires_at' => $now->copy()->addMinutes(30),
            ]);
            Audit::record('identity.scoped_recovery_issued', $user->id);

            return $token;
        });
    }

    public function redeem(string $email, string $realm, string $token, string $password): bool
    {
        $this->requireStaging();
        if (! $this->validRealm($realm) || ! preg_match('/^[a-f0-9]{64}$/D', $token)
            || validator(['password' => $password], ['password' => ['required', 'string', 'max:1024', Password::min(12)->letters()->mixedCase()->numbers()->symbols()]])->fails()) {
            return false;
        }

        return app(RecoveryModeFence::class)->scopedOperation(function () use ($email, $realm, $token, $password): bool {
            $user = $this->lockedEligibleUser($email, $realm);
            if ($user === null) {
                return false;
            }

            $tokens = DB::table('scoped_recovery_tokens')->where('user_id', $user->id);
            $row = (clone $tokens)->where('realm', $realm)->where('security_version', (int) $user->security_version)
                ->where('recovery_generation', (int) $user->recovery_generation)
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($row === null || ! $this->matchesHash($token, $row->token_hash)) {
                return false;
            }

            $hash = Hash::make($password);
            if (Carbon::parse($row->expires_at)->lte(now())) {
                return false;
            }
            $user->password = $hash;
            $user->security_version++;
            $user->remember_token = Str::random(60);
            $user->mfa_pending_secret = null;
            $user->save();
            $tokens->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record('identity.password_reset', $user->id);

            return true;
        });
    }

    /** Test worker checks that the encrypted delivery still refers to a live token. */
    public function isCurrent(string $email, string $realm, string $token): bool
    {
        $this->requireStaging();
        if (! $this->validRealm($realm) || ! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return false;
        }

        return app(RecoveryModeFence::class)->scopedOperation(function () use ($email, $realm, $token): bool {
            $user = $this->lockedEligibleUser($email, $realm);
            if ($user === null) {
                return false;
            }

            $row = DB::table('scoped_recovery_tokens')->where('user_id', $user->id)
                ->where('realm', $realm)->where('security_version', (int) $user->security_version)
                ->where('recovery_generation', (int) $user->recovery_generation)
                ->where('expires_at', '>', now())->first();

            return $row !== null && $this->matchesHash($token, $row->token_hash) && Carbon::parse($row->expires_at)->gt(now());
        });
    }

    /** Bounded expiry-only cleanup; never locks a user after a token row. */
    public function cleanupExpired(int $limit): int
    {
        $this->requireStaging();

        return app(RecoveryModeFence::class)->scopedOperation(fn (): int => DB::delete(<<<'SQL'
WITH expired AS (
    SELECT user_id, realm
    FROM public.scoped_recovery_tokens
    WHERE expires_at <= ?
    ORDER BY expires_at, user_id, realm
    LIMIT ?
    FOR UPDATE SKIP LOCKED
)
DELETE FROM public.scoped_recovery_tokens AS token
USING expired
WHERE token.user_id = expired.user_id AND token.realm = expired.realm
SQL, [now(), max(1, min(100, $limit))]));
    }

    private function matchesHash(string $token, string $hash): bool
    {
        // The scoped store is issued exclusively with the configured Argon2id
        // hasher. Reject unknown or foreign algorithms before Laravel's
        // algorithm-verification exception can poison a queue iteration.
        // Do not disable algorithm verification or catch database failures.
        if (password_get_info($hash)['algoName'] !== 'argon2id') {
            return false;
        }

        return Hash::check($token, $hash);
    }

    private function lockedEligibleUser(string $email, string $realm): ?User
    {
        // Exclusive lock, following IdentityLock's user-first ordering.
        $user = User::where('email', strtolower($email))->lockForUpdate()->first();

        return $user !== null && $user->email_verified_at !== null && WebLoginRealm::allows($user, $realm)
            ? $user
            : null;
    }

    private function validRealm(string $realm): bool
    {
        return in_array($realm, [WebLoginRealm::ORGANIZATION, WebLoginRealm::PLATFORM], true);
    }

    private function requireStaging(): void
    {
        // Deliberately test-only until lifecycle writers, cutover and grants are reviewed.
        if (! app()->environment('testing')) {
            throw new LogicException('Scoped recovery is not activated.');
        }
    }
}
