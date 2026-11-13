<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SessionIdentity
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Auth::user();
        if (! $user || $user->status !== 'active' || (int) $request->session()->get('security_version', 0) !== (int) $user->security_version || time() - (int) $request->session()->get('authenticated_at', 0) > config('foundation.absolute_session_seconds')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, 'Authentication required.');
        }

        return $next($request);
    }
}
