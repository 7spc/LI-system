<?php

use App\Domain\Iam\WebLoginRealm;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FoundationController;
use App\Http\Controllers\ScopedRecoveryController;
use App\Http\Middleware\RequireWebRealm;
use Illuminate\Support\Facades\Route;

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
Route::view('/reset-password', 'identity');

// Unadvertised presentation route; authorization remains in the server-side realm and MFA gates.
Route::get('/platform/sign-in', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-sign-in')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware('throttle:identity');

// No administrative data is returned until the separate audited read boundary exists.
Route::get('/platform/dashboard', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-dashboard')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);
