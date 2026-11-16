<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\NativeOrganizationController;
use App\Http\Middleware\SafeRuntime;

Route::get('/v1/status', static fn () => response()->json([
    'service' => 'li-system',
    'status' => 'bootstrap-only',
]));
// No clinical or IAM endpoints are exposed until authentication, authorization,
// PostgreSQL RLS and audit logging are integrated and tested.

// Disabled-by-default, non-clinical native OAuth pilot. This API route uses
// only a verified bearer credential, never the browser session cookie.
Route::get('/v1/native/organizations/{organization}', [NativeOrganizationController::class, 'show'])
    ->middleware([SafeRuntime::class, 'throttle:native-identity']);
