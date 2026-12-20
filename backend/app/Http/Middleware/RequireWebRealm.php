<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Iam\WebLoginRealm;
use Closure;
use Illuminate\Http\Request;

final class RequireWebRealm
{
    public function handle(Request $request, Closure $next, string $realm): mixed
    {
        if (WebLoginRealm::enabled()) {
            abort_unless($request->session()->get('web_login_realm') === $realm, 403, 'Access denied.');
        }

        return $next($request);
    }
}
