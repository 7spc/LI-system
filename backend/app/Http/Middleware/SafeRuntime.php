<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SafeRuntime
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (app()->environment('production')) {
            abort_if(config('app.debug') || ! config('session.secure') || config('session.driver') !== 'database' || config('cache.default') !== 'database' || config('database.connections.pgsql.sslmode') !== 'verify-full', 503, 'Runtime configuration is not ready.');
            $role = DB::selectOne("SELECT rolsuper,rolbypassrls, pg_has_role(current_user, c.relowner, 'MEMBER') AS owns_schema FROM pg_roles r CROSS JOIN pg_class c WHERE r.rolname=current_user AND c.oid='public.users'::regclass");
            abort_if(! $role || $role->rolsuper || $role->rolbypassrls || $role->owns_schema, 503, 'Runtime role is not restricted.');
        }

        return $next($request);
    }
}
