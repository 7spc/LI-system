<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Registration\NewManagerSetupRedemption;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class NewLaboratoryManagerSetupController
{
    public function page(Request $request): Response
    {
        $this->requireLocalPilot($request);

        return response()->view('laboratory-manager-setup')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function redeem(Request $request, NewManagerSetupRedemption $redemption): JsonResponse
    {
        $this->requireLocalPilot($request);
        $session = $request->session();
        if ($request->user() !== null || $session->has('laboratory_manager_setup')) {
            return response()->json(['redeemed' => false], 422);
        }

        $case = $request->post('case');
        $challenge = $request->post('challenge');
        $proof = $request->post('proof');
        try {
            $continuation = is_string($case) && is_string($challenge) && is_string($proof)
                ? $redemption->redeem(DB::connection(), $case, $challenge, $proof) : null;
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['redeemed' => false], 503);
        }

        if ($continuation === null) {
            return response()->json(['redeemed' => false], 422);
        }

        // A separate, server-side setup credential; neither a login nor a role grant.
        $session->regenerate(true);
        $session->put('laboratory_manager_setup', $continuation);

        return response()->json(['redeemed' => true]);
    }

    private function requireLocalPilot(Request $request): void
    {
        abort_unless(app()->environment('local', 'testing')
            && config('laboratory_manager_setup.enabled') === true
            && config('app.debug') === false
            && config('mail.default') === 'array'
            && config('session.driver') === 'database'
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
