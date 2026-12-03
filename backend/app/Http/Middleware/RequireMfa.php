<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class RequireMfa
{
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless($request->user()->email_verified_at && $request->user()->mfa_confirmed_at && $request->user()->mfa_secret && $request->session()->get('mfa_verified') === true, 403, 'Verified email and MFA required.');

        return $next($request);
    }
}
