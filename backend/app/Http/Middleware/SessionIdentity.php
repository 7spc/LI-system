<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SessionIdentity
{
    public function handle(Request $request, Closure $next): mixed
    {
        $snapshot = Auth::user();
        // Re-read authoritative identity rather than trusting a cached guard model.
        $user = $snapshot instanceof User ? User::find($snapshot->id) : null;
        if (! ($user instanceof User) || $user->status !== 'active' || (int) $request->session()->get('security_version', 0) !== (int) $user->security_version || time() - (int) $request->session()->get('authenticated_at', 0) > config('foundation.absolute_session_seconds')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, 'Authentication required.');
        }

        $realm = $request->session()->get('web_login_realm');
        // Missing epochs (pre-upgrade) and all prior generations require sign-in.
        // A session never becomes valid again even if the mode later repeats.
        if ($request->session()->get('web_login_epoch') !== WebLoginRealm::currentEpoch()
            || (WebLoginRealm::enabled() ? ! WebLoginRealm::allows($user, $realm) : $realm !== null)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, 'Authentication required.');
        }

        Auth::setUser($user);

        return $next($request);
    }
}
