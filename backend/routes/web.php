<?php

use App\Domain\Iam\LaboratoryWorkspaceDirectory;
use App\Domain\Iam\ScopedRecoveryPilot;
use App\Domain\Iam\WebLoginRealm;
use App\Domain\Registration\AdministrativeAudit;
use App\Domain\Registration\PlanCatalog;
use App\Domain\Registration\LaboratoryApproval;
use App\Domain\Geography\IraqCatalog;
use App\Domain\Registration\PlatformDashboard;
use App\Domain\Registration\ReviewQueue;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FoundationController;
use App\Http\Controllers\LaboratoryConfirmationController;
use App\Http\Controllers\LaboratoryIntakeController;
use App\Http\Controllers\LaboratoryTeamController;
use App\Http\Controllers\NewLaboratoryManagerSetupController;
use App\Http\Controllers\ScopedRecoveryController;
use App\Http\Middleware\RequireWebRealm;
use Illuminate\Http\Request;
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
            Route::post('platform/subscriptions/{case}/renew', function (Request $request, string $case, LaboratoryApproval $approval) {
                $approval->renew($request, $case);

                return response()->noContent();
            })->where('case', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->middleware([RequireWebRealm::class.':platform', 'throttle:platform-decisions']);
            Route::post('platform/organizations', [FoundationController::class, 'create'])->middleware(RequireWebRealm::class.':platform');
            Route::post('platform/organizations/renew-admin-invitation', [FoundationController::class, 'renewAdminInvitation'])->middleware(RequireWebRealm::class.':platform');
            Route::middleware(RequireWebRealm::class.':organization')->group(function (): void {
                Route::prefix('organizations/{organization}/laboratory-team')->group(function (): void {
                    Route::get('/', [LaboratoryTeamController::class, 'index']);
                    Route::post('invitations', [LaboratoryTeamController::class, 'invite'])->middleware('throttle:laboratory-team');
                    Route::post('invitations/{invitation}/cancel', [LaboratoryTeamController::class, 'cancel'])
                        ->whereUlid('invitation')->middleware('throttle:laboratory-team');
                    Route::post('members/{membership}', [LaboratoryTeamController::class, 'change'])
                        ->whereUlid('membership')->middleware('throttle:laboratory-team');
                });
                Route::post('invitations/accept', [FoundationController::class, 'accept']);
                Route::get('organizations/{organization}', [FoundationController::class, 'organization']);
                Route::post('organizations/{organization}/invitations', [FoundationController::class, 'invite']);
                Route::delete('organizations/{organization}/memberships/{membership}', [FoundationController::class, 'revoke']);
            });
        });
    });
});

// Offer registration only when the isolated intake is available.
Route::get('/', function (Request $request) {
    return response()->view('laboratory-start', ['intake' => \App\Domain\Registration\LaboratoryIntake::enabled($request)]);
});

Route::post('/portal/support', [\App\Http\Controllers\PortalSupportController::class,'send'])
    ->middleware('throttle:4,1,portal-support');
Route::get('/platform/support', [\App\Http\Controllers\PortalSupportController::class,'inbox'])
    ->middleware(['throttle:identity','identity',RequireWebRealm::class.':platform','mfa']);

Route::get('/registration/plans', function (Request $request) {
    abort_unless(\App\Domain\Registration\LaboratoryIntake::enabled($request),404);

    return response()->view('plan-choices', ['plans'=>PlanCatalog::all()]);
})->middleware('throttle:60,1');

Route::match(['GET','POST'],'/platform/plans',[PlanCatalog::class,'manage'])
    ->middleware(['throttle:identity','identity',RequireWebRealm::class.':platform','mfa','throttle:platform-decisions']);

Route::get('/registration/laboratory', [LaboratoryIntakeController::class, 'form'])
    ->middleware('throttle:identity');
Route::post('/registration/laboratory', [LaboratoryIntakeController::class, 'submit'])
    ->middleware(['throttle:identity', 'throttle:laboratory-intake']);

Route::view('/identity', 'identity');
Route::view('/invitation', 'identity');

Route::middleware(['throttle:identity', 'identity', RequireWebRealm::class.':organization', 'mfa'])->group(function (): void {
    Route::get('/laboratory/workspaces', function (Request $request, LaboratoryWorkspaceDirectory $directory) {
        $page = $directory->page($request);
        if ($request->query('open') === '1' && $request->query('after') === null
            && count($page['laboratories']) === 1 && $page['next'] === null
            && in_array($page['laboratories'][0]->state ?? 'active', ['active', 'soon'], true)) {
            return redirect()->route('laboratory.workspace', ['organization' => $page['laboratories'][0]->organization_id]);
        }

        return response()->view('laboratory-workspace-directory', $page)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    })->name('laboratory.workspace.directory');
    Route::match(['GET','POST'], '/laboratory/{organization}/lis-demo', \App\Http\Controllers\LisDemoController::class)
        ->whereUlid('organization')->name('laboratory.lis-demo');
    Route::get('/laboratory/workspace', [FoundationController::class, 'laboratoryWorkspace'])
        ->name('laboratory.workspace');
});
Route::get('/reset-password', function () {
    abort_if(ScopedRecoveryPilot::enabled(), 404);

    return view('identity');
});

// Synthetic confirmation pilot. GET only presents the form; only POST can record evidence.
Route::get('/registration/email-confirmation', [LaboratoryConfirmationController::class, 'page'])
    ->middleware('throttle:identity');
Route::post('/registration/email-confirmation', [LaboratoryConfirmationController::class, 'confirm'])
    ->middleware(['throttle:identity', 'throttle:laboratory-confirmation']);

// Independent, default-off new-manager setup pilot; no account is created.
Route::get('/registration/manager-setup', [NewLaboratoryManagerSetupController::class, 'page'])
    ->middleware('throttle:identity');
Route::post('/registration/manager-setup', [NewLaboratoryManagerSetupController::class, 'redeem'])
    ->middleware(['throttle:identity', 'throttle:laboratory-manager-setup']);

Route::get('/registration/manager-setup/credentials', [NewLaboratoryManagerSetupController::class, 'credentials'])
    ->middleware('throttle:identity');
Route::post('/registration/manager-setup/credentials', [NewLaboratoryManagerSetupController::class, 'stageCredentials'])
    ->middleware(['throttle:identity', 'throttle:laboratory-manager-enrollment']);

Route::get('/registration/manager-setup/activate', [NewLaboratoryManagerSetupController::class, 'activation'])
    ->middleware('throttle:identity');
Route::post('/registration/manager-setup/activate', [NewLaboratoryManagerSetupController::class, 'activate'])
    ->middleware(['throttle:identity', 'throttle:laboratory-manager-activation']);

Route::middleware(['throttle:identity', 'identity', RequireWebRealm::class.':organization', 'mfa'])
    ->group(function (): void {
        Route::get('/registration/existing-manager/activate', [NewLaboratoryManagerSetupController::class, 'existingActivation']);
        Route::post('/registration/existing-manager/activate', [NewLaboratoryManagerSetupController::class, 'activateExisting'])
            ->middleware('throttle:laboratory-manager-activation');
    });

// Unadvertised presentation route; authorization remains in the server-side realm and MFA gates.
Route::get('/platform/sign-in', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-sign-in')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware('throttle:identity');

// Only the isolated rehearsal installs the scoped, audited dashboard reader.
Route::get('/api/v1/platform/dashboard', function (Request $request, PlatformDashboard $dashboard) {
    return response()->json($dashboard->read($request))->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::get('/api/v1/platform/geography', function (Request $request, IraqCatalog $catalog) {
    return response()->json($catalog->read($request))
        ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::post('/api/v1/platform/audit', function (Request $request, AdministrativeAudit $audit) {
    return response()->json($audit->read($request))->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa', 'throttle:administrative-audit']);

Route::get('/platform/dashboard', function (Request $request) {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-dashboard', [
        'connected' => PlatformDashboard::enabled($request),
        'geographyEnabled' => IraqCatalog::enabled($request),
        'auditEnabled' => AdministrativeAudit::enabled($request),
    ])->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::match(['GET', 'POST'], '/platform/laboratory-applications', function (Request $request, ReviewQueue $queue) {
    return response()->view('platform-review-queue', $queue->read($request))->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

Route::middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa'])->group(function (): void {
    Route::get('/platform/laboratory-applications/{case}/approval', function (Request $request, string $case, LaboratoryApproval $approval) {
        return response()->view('platform-laboratory-approval', [
            'case' => $case, 'candidate' => $approval->candidate($request, $case),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    })->where('case', '[0-7][0-9A-HJKMNP-TV-Z]{25}');
    Route::post('/platform/laboratory-applications/{case}/evidence', function (Request $request, string $case, LaboratoryApproval $approval) {
        $approval->attest($request, $case);

        return redirect('/platform/laboratory-applications/'.$case.'/approval', 303);
    })->where('case', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->middleware('throttle:platform-decisions');
    Route::post('/platform/laboratory-applications/{case}/reject', function (Request $request, string $case, LaboratoryApproval $approval) {
        $approval->reject($request, $case);

        return redirect('/platform/laboratory-applications', 303)->with('decision', 'تم رفض الطلب وتسجيل السبب.');
    })->where('case', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->middleware('throttle:platform-decisions');
    Route::post('/platform/laboratory-applications/{case}/approval', function (Request $request, string $case, LaboratoryApproval $approval) {
        $approval->approve($request, $case);

        return response()->view('platform-laboratory-approval', ['case' => $case, 'candidate' => null])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    })->where('case', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->middleware('throttle:platform-decisions');
});

Route::get('/platform/invitations/renew', function () {
    abort_unless(WebLoginRealm::enabled(), 404);

    return response()->view('platform-invitation-renewal')->header('X-Robots-Tag', 'noindex, nofollow');
})->middleware(['throttle:identity', 'identity', RequireWebRealm::class.':platform', 'mfa']);

// Browser form completion uses the same audited invalidation as the JSON API.
Route::post('/platform/sign-out', function (Request $request, AuthController $auth) {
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

Route::get('/patient',[\App\Http\Controllers\PatientPortal::class,'handle'])->name('patient.home');
Route::post('/patient',[\App\Http\Controllers\PatientPortal::class,'handle'])->middleware('throttle:15,1');
