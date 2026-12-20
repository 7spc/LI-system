<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Registration\InitialEmailConfirmation;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class LaboratoryConfirmationController
{
    public function page(Request $request): Response
    {
        $this->requireLocalPilot($request);

        return response()->view('laboratory-email-confirmation')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function confirm(Request $request, InitialEmailConfirmation $confirmation): JsonResponse
    {
        $this->requireLocalPilot($request);

        // Proof never comes from query parameters and is never flashed to session.
        $case = $request->post('case');
        $challenge = $request->post('challenge');
        $proof = $request->post('proof');
        try {
            $ok = is_string($case) && is_string($challenge) && is_string($proof)
                && $confirmation->confirm(DB::connection(), $case, $challenge, $proof);
        } catch (QueryException) {
            return response()->json(['confirmed' => false], 503);
        }

        return response()->json(['confirmed' => $ok], $ok ? 200 : 422);
    }

    private function requireLocalPilot(Request $request): void
    {
        abort_unless(app()->environment('local', 'testing')
            && config('laboratory_confirmation.enabled') === true
            && config('app.debug') === false
            && config('mail.default') === 'array'
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && config('database.connections.pgsql.username') === 'li_app'
            && $request->server('REMOTE_ADDR') === '127.0.0.1'
            && $request->getHost() === '127.0.0.1'
            && ! $request->headers->has('Forwarded')
            && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host'), 404);
    }
}
