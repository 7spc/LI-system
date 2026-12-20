<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\RuntimeDatabaseBoundary;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

final class SafeRuntime
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (app()->environment('production')) {
            abort_if(config('app.debug') || ! config('session.secure') || config('session.driver') !== 'database' || config('cache.default') !== 'database' || config('database.connections.pgsql.sslmode') !== 'verify-full', 503, 'Runtime configuration is not ready.');
            try {
                $allowed = app(RuntimeDatabaseBoundary::class)->allows();
            } catch (QueryException) {
                // Missing schema, unavailable DB or failed privilege query is
                // not permission to serve a protected request.
                $allowed = false;
            }
            abort_unless($allowed, 503, 'Runtime role is not restricted.');
        }

        return $next($request);
    }
}
