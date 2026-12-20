<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Iam\WebLoginRealm;
use App\Domain\Iam\ScopedRecoveryPilot;
use App\Services\ScopedRecoveryTokens;
use App\Services\RecoveryModeFence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class ScopedRecoveryController
{
    public function organizationRequest(Request $request): mixed
    {
        return $this->enqueue($request, WebLoginRealm::ORGANIZATION);
    }

    public function platformRequest(Request $request): mixed
    {
        return $this->enqueue($request, WebLoginRealm::PLATFORM);
    }

    public function organizationReset(Request $request, ScopedRecoveryTokens $tokens): mixed
    {
        return $this->reset($request, $tokens, WebLoginRealm::ORGANIZATION);
    }

    public function platformReset(Request $request, ScopedRecoveryTokens $tokens): mixed
    {
        return $this->reset($request, $tokens, WebLoginRealm::PLATFORM);
    }

    private function requireTestPilot(): void
    {
        abort_unless(ScopedRecoveryPilot::enabled(), 404);
    }

    private function enqueue(Request $request, string $realm): mixed
    {
        $this->requireTestPilot();
        $data = $request->validate([
            'email' => 'required|email|max:254',
            'realm' => 'prohibited',
            'role' => 'prohibited',
            'platform_role' => 'prohibited',
        ]);
        // Do not query the identity or issue a token on this HTTP path.
        // Both the email and server-selected realm are authenticated ciphertext.
        $now = now();
        app(RecoveryModeFence::class)->scopedOperation(fn () => DB::table('scoped_recovery_requests')->insert([
            'id' => (string) Str::ulid(),
            'encrypted_payload' => Crypt::encryptString(json_encode([
                'email' => strtolower($data['email']),
                'realm' => $realm,
            ], JSON_THROW_ON_ERROR)),
            'created_at' => $now,
            'available_at' => $now,
            'expires_at' => $now->copy()->addMinutes(30),
        ]));

        return response()->json(['message' => 'If the account is eligible, a recovery email will be sent.'], 202);
    }

    private function reset(Request $request, ScopedRecoveryTokens $tokens, string $realm): mixed
    {
        $this->requireTestPilot();
        $data = $request->validate([
            'email' => 'required|email|max:254',
            'token' => 'required|string|max:64',
            'password' => ['required', 'string', 'confirmed', 'max:1024', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
            'realm' => 'prohibited',
            'role' => 'prohibited',
            'platform_role' => 'prohibited',
        ]);

        abort_unless($tokens->redeem($data['email'], $realm, $data['token'], $data['password']), 422, 'Recovery request is invalid or expired.');

        return response()->noContent();
    }
}
