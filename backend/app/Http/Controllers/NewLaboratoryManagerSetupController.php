<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Registration\ExistingManagerActivation;
use App\Domain\Registration\NewManagerActivation;
use App\Domain\Registration\NewManagerEnrollment;
use App\Domain\Registration\NewManagerSetupRedemption;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

final class NewLaboratoryManagerSetupController
{
    public function page(Request $request): Response
    {
        $this->requireLocalPilot($request);

        return response()->view('laboratory-manager-setup')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function redeem(Request $request, NewManagerSetupRedemption $redemption, NewManagerEnrollment $enrollment): JsonResponse
    {
        $this->requireLocalPilot($request);
        $session = $request->session();
        if ($request->user() !== null || $session->has(NewManagerEnrollment::SESSION)) {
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
        $enrollment->open($session, $continuation);

        return response()->json(['redeemed' => true]);
    }

    public function credentials(Request $request, NewManagerEnrollment $enrollment): Response
    {
        $this->requireLocalPilot($request);
        $flow = $request->user() === null ? $enrollment->resolve($request->session()) : null;
        abort_if($flow === null, 404);

        try {
            $available = $enrollment->available(DB::connection(), $flow['digest']);
        } catch (QueryException $exception) {
            report($exception);
            abort(503);
        }
        abort_unless($available, 404);

        return response()->view('laboratory-manager-credentials', ['secret' => $flow['secret']])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function stageCredentials(Request $request, NewManagerEnrollment $enrollment): Response
    {
        $this->requireLocalPilot($request);
        $flow = $request->user() === null ? $enrollment->resolve($request->session()) : null;
        abort_if($flow === null, 404);
        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', 'max:128', Password::min(12)->mixedCase()->numbers()->symbols()],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ]);
        try {
            $staged = $enrollment->stage(DB::connection(), $flow['digest'], $flow['secret'], $data['password'], $data['code']);
        } catch (QueryException $exception) {
            report($exception);
            abort(503);
        }
        abort_unless($staged, 422, 'Manager setup could not be verified.');

        return response()->view('laboratory-manager-enrolled')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function activation(Request $request, NewManagerEnrollment $enrollment, NewManagerActivation $activation): Response
    {
        $this->requireLocalPilot($request);
        abort_unless(config('laboratory_manager_setup.activation_enabled') === true, 404);
        $flow = $request->user() === null ? $enrollment->resolve($request->session()) : null;
        abort_if($flow === null, 404);

        try {
            abort_unless($activation->available(DB::connection(), $flow['digest']), 404);
        } catch (QueryException $exception) {
            report($exception);
            abort(503);
        }

        return response()->view('laboratory-manager-activation')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function activate(Request $request, NewManagerEnrollment $enrollment, NewManagerActivation $activation): Response
    {
        $this->requireLocalPilot($request);
        abort_unless(config('laboratory_manager_setup.activation_enabled') === true, 404);
        $flow = $request->user() === null ? $enrollment->resolve($request->session()) : null;
        abort_if($flow === null, 404);
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'organization_id' => 'prohibited', 'user_id' => 'prohibited', 'email' => 'prohibited',
            'tier' => 'prohibited', 'term' => 'prohibited', 'role' => 'prohibited',
        ]);
        try {
            $codes = $activation->activate(DB::connection(), $flow['digest'], $data['code']);
        } catch (QueryException $exception) {
            report($exception);
            abort($exception->getCode() === '23505' ? 409 : 503);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->view('laboratory-manager-activated', ['codes' => $codes])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function existingActivation(Request $request): Response
    {
        $this->requireLocalPilot($request);
        abort_unless(config('laboratory_manager_setup.existing_activation_enabled') === true, 404);

        return response()->view('laboratory-existing-manager-activation')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function activateExisting(Request $request, ExistingManagerActivation $activation): Response
    {
        $this->requireLocalPilot($request);
        abort_unless(config('laboratory_manager_setup.existing_activation_enabled') === true, 404);
        $actor = $request->user();
        $epoch = $request->session()->get('web_login_epoch');
        abort_unless($actor instanceof User && is_string($epoch), 401);
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'organization_id' => 'prohibited', 'user_id' => 'prohibited', 'email' => 'prohibited',
            'tier' => 'prohibited', 'term' => 'prohibited', 'role' => 'prohibited',
        ]);
        try {
            $activation->activate(DB::connection(), $actor, $epoch, $data['token'], $data['code']);
        } catch (QueryException $exception) {
            report($exception);
            abort($exception->getCode() === '23505' ? 409 : 503);
        }

        return response()->view('laboratory-existing-manager-activated')->header('X-Robots-Tag', 'noindex, nofollow');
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
