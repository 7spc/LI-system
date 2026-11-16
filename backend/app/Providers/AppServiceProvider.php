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
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(20)->by('ip:'.$r->ip()), Limit::perMinute(5)->by('account:'.hash('sha256', strtolower((string) $r->input('email'))))]);
        RateLimiter::for('identity', fn (Request $r) => Limit::perMinute(60)->by($r->user()->id ?? $r->ip()));
        RateLimiter::for('mfa', fn (Request $r) => Limit::perMinute(5)->by($r->user()->id ?? $r->ip()));
        RateLimiter::for('native-identity', fn (Request $r) => Limit::perMinute(30)->by('native-ip:'.$r->ip()));
        RateLimiter::for('recovery', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perMinute(2)->by(hash('sha256', strtolower((string) $r->input('email'))))]);
        ResetPassword::createUrlUsing(fn ($u, $token) => rtrim((string) config('foundation.frontend_url'), '/').'/reset-password#'.http_build_query(['token' => $token, 'email' => $u->email]));
    }
}
