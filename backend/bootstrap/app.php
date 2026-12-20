<?php

declare(strict_types=1);
use App\Http\Middleware\Csrf;
use App\Services\RecoveryModeMismatch;
use App\Http\Middleware\RequireMfa;
use App\Http\Middleware\SafeRuntime;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [SafeRuntime::class], replace: [ValidateCsrfToken::class => Csrf::class]);
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['identity' => SessionIdentity::class, 'mfa' => RequireMfa::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (RecoveryModeMismatch $e) => response()->json(['message' => 'Recovery is temporarily unavailable.'], 503));
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => true);
        $exceptions->report(function (QueryException $e): bool {
            Log::error('Database operation failed.', ['sqlstate' => $e->getCode()]);

            return false;
        });
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'token', 'code', 'recovery_code']);
    })
    ->create();
