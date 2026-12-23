<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(20)->by('ip:'.$r->ip()), Limit::perMinute(5)->by('account:'.hash('sha256', self::accountKey($r)))]);
        RateLimiter::for('identity', fn (Request $r) => Limit::perMinute(60)->by($r->user()->id ?? $r->ip()));
        RateLimiter::for('administrative-audit', fn (Request $r) => Limit::perMinute(20)->by('audit:'.($r->user()->id ?? $r->ip())));
        RateLimiter::for('platform-decisions', fn (Request $r) => Limit::perMinute(20)->by('decision:'.($r->user()->id ?? $r->ip())));
        RateLimiter::for('mfa', fn (Request $r) => Limit::perMinute(5)->by($r->user()->id ?? $r->ip()));
        RateLimiter::for('native-identity', fn (Request $r) => Limit::perMinute(30)->by('native-ip:'.$r->ip()));
        RateLimiter::for('laboratory-team', fn (Request $r) => [
            Limit::perMinute(24)->by('team-actor:'.$r->user()?->id),
            Limit::perMinute(60)->by('team-lab:'.hash('sha256', (string) $r->route('organization'))),
        ]);
        RateLimiter::for('laboratory-intake', fn (Request $r) => [
            Limit::perMinute(12)->by('intake-ip:'.$r->ip()),
            Limit::perMinute(6)->by('intake-session:'.hash('sha256', $r->session()->getId())),
        ]);
        RateLimiter::for('laboratory-confirmation', fn (Request $r) => [
            Limit::perMinute(12)->by('address:'.$r->ip()),
            Limit::perMinute(6)->by('session:'.hash('sha256', $r->session()->getId())),
        ]);
        RateLimiter::for('laboratory-manager-setup', fn (Request $r) => [
            Limit::perMinute(12)->by('address:'.$r->ip()),
            Limit::perMinute(6)->by('session:'.hash('sha256', $r->session()->getId())),
        ]);
        RateLimiter::for('laboratory-manager-enrollment', fn (Request $r) => [
            Limit::perMinute(10)->by('address:'.$r->ip()),
            Limit::perMinute(5)->by('session:'.hash('sha256', $r->session()->getId())),
        ]);
        RateLimiter::for('laboratory-manager-activation', fn (Request $r) => [
            Limit::perMinute(10)->by('address:'.$r->ip()),
            Limit::perMinute(5)->by('session:'.hash('sha256', $r->session()->getId())),
        ]);
        RateLimiter::for('recovery', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perMinute(2)->by(hash('sha256', self::accountKey($r)))]);
        ResetPassword::createUrlUsing(fn ($u, $token) => rtrim((string) config('foundation.frontend_url'), '/').'/reset-password#'.http_build_query(['token' => $token, 'email' => $u->email]));
    }

    private static function accountKey(Request $request): string
    {
        // Rate limit before validation without casting attacker-controlled arrays.
        $email = $request->input('email');

        return is_string($email) && strlen($email) <= 254 ? strtolower(trim($email)) : 'invalid-email';
    }
}
