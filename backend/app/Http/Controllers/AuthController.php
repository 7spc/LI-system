<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\WebLoginRealm;
use App\Domain\Iam\ScopedRecoveryPilot;
use App\Models\User;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use PragmaRX\Google2FA\Google2FA;

final class AuthController
{
    public function csrf(Request $r): mixed
    {
        return response()->json(['csrf_token' => $r->session()->token()]);
    }

    public function login(Request $r): mixed
    {
        return $this->authenticate($r, WebLoginRealm::enabled() ? WebLoginRealm::ORGANIZATION : null);
    }

    public function platformLogin(Request $r): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);

        return $this->authenticate($r, WebLoginRealm::PLATFORM);
    }

    private function authenticate(Request $r, ?string $realm): mixed
    {
        $realmEpoch = WebLoginRealm::currentEpoch();
        $data = $r->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:1024', 'remember' => 'prohibited', 'realm' => 'prohibited', 'role' => 'prohibited', 'platform_role' => 'prohibited']);
        $user = DB::transaction(function () use ($data, $realm): ?User {
            $user = User::where('email', strtolower($data['email']))->lockForUpdate()->first();
            $dummy = '$argon2id$v=19$m=65536,t=4,p=1$U2FsdFNhbHRTYWx0U2FsdA$Y1ZYkDgT/q5M9lvO6INzQpZrpzbbsTKDwZk7MLz1jQQ';
            $valid = Hash::check($data['password'], $user->password ?? $dummy);
            if (! $valid || ! $user || $user->status !== 'active' || ($realm !== null && ! WebLoginRealm::allows($user, $realm))) {
                Audit::record('identity.login_failed');

                return null;
            }
            if (Hash::needsRehash($user->password)) {
                $user->password = Hash::make($data['password']);
                $user->save();
                // Capture the trigger-updated version while still holding the row lock.
                $user->refresh();
            }
            Audit::record('identity.password_verified', $user->id);

            return $user;
        });
        abort_unless($user !== null, 422, 'Invalid credentials.');
        // Clear previous realm and MFA assurance before a successful account switch.
        $r->session()->invalidate();
        Auth::login($user, false);
        $r->session()->regenerate();
        $r->session()->put(['security_version' => (int) $user->security_version, 'authenticated_at' => time(), 'mfa_verified' => false,
            'web_login_epoch' => $realmEpoch]);

        if ($realm !== null) {
            $r->session()->put('web_login_realm', $realm);
        }

        return response()->json(['mfa_required' => true, 'mfa_enrolled' => (bool) $user->mfa_confirmed_at]);
    }

    public function logout(Request $r): mixed
    {
        try {
            Audit::record('identity.logout', $r->user()?->id);
        } finally {
            Auth::logout();
            $r->session()->invalidate();
            $r->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $r): mixed
    {
        return response()->json(['id' => $r->user()->id, 'email' => $r->user()->email, 'mfa_verified' => $r->session()->get('mfa_verified', false)]);
    }

    public function enroll(Request $r): mixed
    {
        $r->validate(['password' => 'required|string|max:1024']);
        $secret = (new Google2FA)->generateSecretKey(32);
        $binding = DB::transaction(function () use ($r, $secret): string {
            $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && (int) $user->security_version === (int) $r->session()->get('security_version'), 401);
            abort_unless(Hash::check($r->string('password')->toString(), $user->password), 422, 'Invalid credentials.');
            // A partial/corrupt confirmed-factor record is not a fresh enrollment.
            abort_if($user->mfa_confirmed_at !== null || $user->mfa_secret !== null, 409, 'Enrollment unavailable.');
            $user->mfa_pending_secret = Crypt::encryptString($secret);
            $user->save();

            return hash('sha256', $user->mfa_pending_secret);
        });
        $r->session()->put(['mfa_enrollment_at' => time(), 'mfa_enrollment_binding' => $binding]);

        return response()->json(['secret' => $secret, 'uri' => 'otpauth://totp/'.rawurlencode('LI-System:'.$r->user()->email).'?secret='.$secret.'&issuer=LI-System&digits=6&period=30']);
    }

    public function confirmEnrollment(Request $r): mixed
    {
        $r->validate(['code' => 'required|digits:6']);
        abort_if(time() - (int) $r->session()->get('mfa_enrollment_at', 0) > 300, 403, 'Restart enrollment.');
        $result = DB::transaction(function () use ($r): array {
            $u = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($u->status === 'active' && (int) $u->security_version === (int) $r->session()->get('security_version'), 401);
            abort_if($u->mfa_confirmed_at !== null || $u->mfa_secret !== null || ! $u->mfa_pending_secret, 409, 'Enrollment unavailable.');
            $binding = $r->session()->get('mfa_enrollment_binding');
            abort_unless(is_string($binding) && hash_equals(hash('sha256', $u->mfa_pending_secret), $binding), 403, 'Restart enrollment.');
            $step = (new Google2FA)->verifyKeyNewer(Crypt::decryptString($u->mfa_pending_secret), (string) $r->input('code'), 0, 1);
            abort_if($step === false, 422, 'Invalid MFA code.');
            $codes = array_map(fn () => bin2hex(random_bytes(16)), range(1, 8));
            $u->mfa_secret = $u->mfa_pending_secret;
            $u->mfa_pending_secret = null;
            $u->mfa_last_step = $step;
            $u->mfa_confirmed_at = now();
            $u->recovery_codes = array_map(fn ($c) => hash('sha256', $c), $codes);
            $u->save();
            $u->refresh();
            Audit::record('identity.mfa_enrolled', $u->id);

            return ['codes' => $codes, 'security_version' => (int) $u->security_version];
        });
        $r->session()->regenerate();
        $r->session()->put(['mfa_verified' => true, 'step_up_at' => time(), 'security_version' => $result['security_version']]);
        $r->session()->forget(['mfa_enrollment_at', 'mfa_enrollment_binding']);

        return response()->json(['recovery_codes' => $result['codes']]);
    }

    public function challenge(Request $r, Mfa $mfa): mixed
    {
        $r->validate(['code' => 'required|string|max:64']);
        abort_unless($mfa->verify($r->user(), $r->string('code')->toString()), 422, 'Invalid MFA code.');
        $r->session()->regenerate();
        $r->session()->put(['mfa_verified' => true, 'step_up_at' => time()]);

        return response()->noContent();
    }

    public function revokeAll(Request $r): mixed
    {
        $r->validate(['password' => 'required|string|max:1024']);
        DB::transaction(function () use ($r): void {
            $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && (int) $user->security_version === (int) $r->session()->get('security_version'), 401);
            abort_unless(Hash::check($r->string('password')->toString(), $user->password), 422, 'Invalid credentials.');
            $user->increment('security_version');
            DB::table('sessions')->where('user_id', $r->user()->id)->delete();
            Audit::record('identity.sessions_revoked', $r->user()->id);
        });

        return $this->logout($r);
    }

    public function forgot(Request $r): mixed
    {
        abort_if(ScopedRecoveryPilot::enabled() || config('foundation.recovery_mode_fence_test_enabled') === true, 404);
        $data = $r->validate(['email' => 'required|email|max:254']);
        app(\App\Services\LegacyRecoveryQueue::class)->enqueue($data['email']);

        return response()->json(['message' => 'If the account is eligible, a recovery email will be sent.'], 202);
    }

    public function reset(Request $r): mixed
    {
        abort_if(ScopedRecoveryPilot::enabled() || config('foundation.recovery_mode_fence_test_enabled') === true, 404);
        $data = $r->validate(['email' => 'required|email|max:254', 'token' => 'required|string|max:256', 'password' => ['required', 'confirmed', 'max:1024', PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()]]);
        $data['email'] = strtolower($data['email']);
        $status = DB::transaction(function () use ($data): string {
            // Serialize resets for this identity so a token cannot be consumed twice concurrently.
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (! $user || $user->status !== 'active' || $user->email_verified_at === null) {
                return Password::INVALID_USER;
            }
            // Keep the broker hash/expiry validation, but also require the
            // immutable identity and generation captured on token insertion.
            // Lock token after user so a concurrent replacement cannot swap
            // the row between binding validation and broker consumption.
            $binding = DB::table('password_reset_tokens')->where('email', $data['email'])
                ->lockForUpdate()->first(['user_id', 'security_version', 'recovery_generation']);
            if ($binding === null || $binding->user_id !== $user->id
                || (int) $binding->security_version !== (int) $user->security_version
                || (int) $binding->recovery_generation !== (int) $user->recovery_generation) {
                return Password::INVALID_TOKEN;
            }

            // Match delivery eligibility; the broker must not reset an inactive identity.
            return Password::reset($data + ['status' => 'active'], function (User $u, string $password): void {
                $u->password = Hash::make($password);
                $u->security_version++;
                $u->remember_token = Str::random(60);
                // Invalidate unfinished MFA enrollment without removing confirmed factors.
                $u->mfa_pending_secret = null;
                $u->save();
                DB::table('sessions')->where('user_id', $u->id)->delete();
                Audit::record('identity.password_reset', $u->id);
            });
        });
        abort_unless($status === Password::PASSWORD_RESET, 422, 'Recovery request is invalid or expired.');

        return response()->noContent();
    }
}
