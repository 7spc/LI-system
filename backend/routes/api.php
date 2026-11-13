<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/v1/status', static fn () => response()->json([
    'service' => 'li-system',
    'status' => 'bootstrap-only',
]));
// No clinical or IAM endpoints are exposed until authentication, authorization,
// PostgreSQL RLS and audit logging are integrated and tested.
