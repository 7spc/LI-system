<?php

use App\Domain\Iam\WebLoginRealm;
use App\Domain\Iam\ScopedRecoveryPilot;
use App\Domain\Registration\LocalReviewQueue;
use App\Domain\Registration\LocalPlanChoice;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FoundationController;
use App\Http\Controllers\ScopedRecoveryController;
use App\Http\Middleware\RequireWebRealm;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

Route::prefix('api/v1')->middleware('throttle:identity')->group(function (): void {
    Route::get('auth/csrf', [AuthController::class, 'csrf']);
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('platform/auth/login', [AuthController::class, 'platformLogin'])->middleware('throttle:login');
    Route::post('auth/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:recovery');
    Route::post('auth/reset-password', [AuthController::class, 'reset'])->middleware('throttle:recovery');
    // Test-only pilot; the controller also rejects all non-testing environments.
    Route::post('auth/scoped-recovery/request', [ScopedRecoveryController::class, 'organizationRequest'])->middleware('throttle:recovery');
    Route::post('auth/scoped-recovery/reset', [ScopedRecoveryController::class, 'organizationReset'])->middleware('throttle:recovery');
    Route::post('platform/auth/scoped-recovery/request', [ScopedRecoveryController::class, 'platformRequest'])->middleware('throttle:recovery');
    Route::post('platform/auth/scoped-recovery/reset', [ScopedRecoveryController::class, 'platformReset'])->middleware('throttle:recovery');
    Route::post('invitations/register', [FoundationController::class, 'registerInvite'])->middleware('throttle:recovery');
    Route::middleware('identity')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/mfa/enroll', [AuthController::class, 'enroll'])->middleware('throttle:mfa');
        Route::post('auth/mfa/confirm', [AuthController::class, 'confirmEnrollment'])->middleware('throttle:mfa');
        Route::post('auth/mfa/challenge', [AuthController::class, 'challenge'])->middleware('throttle:mfa');
        Route::post('auth/sessions/revoke-all', [AuthController::class, 'revokeAll'])->middleware('throttle:mfa');
        Route::middleware('mfa')->group(function (): void {
            Route::post('platform/organizations', [FoundationController::class, 'create'])->middleware(RequireWebRealm::class.':platform');
            Route::post('platform/organizations/renew-admin-invitation', [FoundationController::class, 'renewAdminInvitation'])->middleware(RequireWebRealm::class.':platform');
            Route::middleware(RequireWebRealm::class.':organization')->group(function (): void {
                Route::post('invitations/accept', [FoundationController::class, 'accept']);
                Route::get('organizations/{organization}', [FoundationController::class, 'organization']);
                Route::post('organizations/{organization}/invitations', [FoundationController::class, 'invite']);
                Route::delete('organizations/{organization}/memberships/{membership}', [FoundationController::class, 'revoke']);
            });
        });
    });
});

// Public presentation only; account actions stay disabled pending realm review.
Route::view('/', 'landing');

Route::view('/identity', 'identity');
Route::view('/invitation', 'identity');
Route::get('/reset-password', function () {
    abort_if(ScopedRecoveryPilot::enabled(), 404);

    return view('identity');
});

// Unadvertised presentation route; authorization remains in the server-side realm and MFA gates.
Route::get('/platform/sign-in', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-sign-in')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware('throttle:identity');

// Ordinary deployments keep the shell. The local-only candidate reads synthetic
// data under the same identity gates; pagination uses POST to keep cursors out of URLs.
Route::get('/platform/dashboard', function (Request $request) {
    abort_unless(WebLoginRealm::enabled(), 404);
    $data = LocalReviewQueue::available($request) ? LocalReviewQueue::read($request) : [];

    return response()->view('platform-dashboard', $data)->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::post('/platform/dashboard/registration-page', function (Request $request) {
    abort_unless(LocalReviewQueue::available($request), 404);
    abort_unless($request->query() === [], 422, 'Invalid review page.');
    $request->validate(['queue_after' => 'required|string|max:2048']);

    return response()->view('platform-dashboard', LocalReviewQueue::read($request))
        ->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::get('/platform/invitations/renew', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-invitation-renewal')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa'])->group(function (): void {
    Route::get('/platform/dashboard/local-review/{id}', function (Request $request, string $id) {
        return response()->view('platform-local-plan-choice', LocalPlanChoice::details($request, $id))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    })->whereUlid('id');
    Route::post('/platform/dashboard/local-review/{id}', function (Request $request, string $id) {
        LocalPlanChoice::choose($request, $id);

        return redirect('/platform/dashboard/local-review/'.$id, 303);
    })->whereUlid('id');
});

// Browser form completion uses the same audited invalidation as the JSON API.
Route::post('/platform/sign-out', function (\Illuminate\Http\Request $request, AuthController $auth) {
    abort_unless(WebLoginRealm::enabled(), 404);
    $auth->logout($request);

    return redirect('/platform/sign-in', 303);
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform']);

// Isolated synthetic recovery pages. Never linked from the public landing.
foreach ([
    '/recovery/request' => ['organization', false],
    '/recovery/reset' => ['organization', true],
    '/platform/recovery/request' => ['platform', false],
    '/platform/recovery/reset' => ['platform', true],
] as $path => [$realm, $reset]) {
    Route::get($path, function () use ($realm, $reset) {
        abort_unless(ScopedRecoveryPilot::enabled(), 404);
        $prefix = $realm === WebLoginRealm::PLATFORM ? '/platform' : '';
        $api = '/api/v1'.$prefix.'/auth/scoped-recovery/';

        return response()->view('scoped-recovery', [
            'platform' => $realm === WebLoginRealm::PLATFORM,
            'reset' => $reset,
            'endpoint' => $api.($reset ? 'reset' : 'request'),
            'requestPath' => $prefix.'/recovery/request',
            'loginPath' => $realm === WebLoginRealm::PLATFORM ? '/platform/sign-in' : '/identity',
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    })->middleware('throttle:identity');
}
