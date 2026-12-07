<?php

declare(strict_types=1);

use App\Domain\Registration\InitialEmailConfirmation;
use App\Http\Middleware\RequireWebRealm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$backend = dirname(__DIR__, 3).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->booted(static function () use ($app): void {
    if (PHP_SAPI !== 'cli-server' || ! $app->environment('testing')
        || config('database.connections.pgsql.database') !== 'li_test'
        || config('database.connections.pgsql.host') !== '127.0.0.1'
        || config('database.connections.pgsql.username') !== 'li_app') {
        return;
    }

    Route::middleware(['web', 'throttle:identity'])->group(static function (): void {
        Route::get('/confirm', static function () {
            return response()->view('registration-rehearsal::confirm')->header('X-Robots-Tag', 'noindex, nofollow');
        });
        Route::get('/registration-confirm.js', static fn () => response(
            file_get_contents(__DIR__.'/confirm.js'), 200, ['Content-Type' => 'text/javascript; charset=utf-8']
        ));
        Route::post('/confirm', static function (Request $request, InitialEmailConfirmation $confirmation) {
            $case = $request->input('case');
            $challenge = $request->input('challenge');
            $proof = $request->input('proof');
            if (! is_string($case) || ! is_string($challenge) || ! is_string($proof)
                || ! $confirmation->confirm(DB::connection(), $case, $challenge, $proof)) {
                return response()->json(['confirmed' => false], 422);
            }

            return response()->json(['confirmed' => true], 200);
        });
    });
    require_once __DIR__.'/ReviewController.php';
    $casePattern = '[0-7][0-9A-HJKMNP-TV-Z]{25}';
    Route::middleware(['web', 'identity', RequireWebRealm::class.':platform', 'mfa', 'throttle:identity'])
        ->group(static function () use ($casePattern): void {
            Route::get('/platform/registration-review/{case}', [RegistrationFixtureReviewController::class, 'view'])
                ->where('case', $casePattern);
            Route::post('/platform/registration-review/{case}', [RegistrationFixtureReviewController::class, 'record'])
                ->where('case', $casePattern)->middleware('throttle:mfa');
        });
    require_once __DIR__.'/ActivationController.php';
    Route::post('/registration/setup/{case}', [RegistrationFixtureActivationController::class, 'activate'])
        ->where('case', $casePattern)
        ->middleware(['web', 'identity', RequireWebRealm::class.':organization', 'mfa', 'throttle:mfa']);
    require_once __DIR__.'/EnrollmentController.php';
    Route::post('/registration/enroll/{case}', [RegistrationFixtureEnrollmentController::class, 'enroll'])
        ->where('case', $casePattern)->middleware(['web', 'throttle:recovery']);
    $app['view']->addNamespace('registration-rehearsal', __DIR__);
});
$app->handleRequest(Request::capture());
