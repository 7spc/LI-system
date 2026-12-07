<?php

declare(strict_types=1);

use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class RegistrationFixtureEnrollmentController
{
    public function enroll(Request $request, string $case): mixed
    {
        abort_unless(WebLoginRealm::enabled(), 404);
        abort_if($request->user() !== null, 409);
        $data = $request->validate([
            'email' => 'required|string|email|max:254',
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'password' => ['required', 'confirmed', 'max:1024', Password::min(12)->mixedCase()->numbers()->symbols()],
            'role' => 'prohibited',
            'user_id' => 'prohibited',
            'organization_id' => 'prohibited',
        ]);
        $email = strtolower($data['email']);
        abort_unless(str_ends_with($email, '@example.test'), 422);
        $activation = bin2hex(random_bytes(32));

        DB::transaction(static function () use ($case, $data, $email, $activation): void {
            $id = strtolower((string) Str::ulid());
            $binding = hash_hmac('sha256', 'fixture-new-manager:'.$email, (string) config('app.key'));
            $claimed = DB::selectOne('SELECT lab_registration.claim_fixture_new_manager(?, ?, ?, ?, ?) AS claimed', [
                $case, $binding, hash('sha256', $data['token']), $id, hash('sha256', $activation),
            ], false);
            abort_unless($claimed?->claimed === true && ! User::where('email', $email)->exists(), 409, 'No current setup for this address.');
            $user = new User;
            $user->id = $id;
            $user->email = $email;
            $user->password = Hash::make($data['password']);
            $user->email_verified_at = now();
            $user->save();
            Audit::record('registration.fixture_new_manager_enrolled', $id, null, $case);
        });

        // Separate one-use proof, captured by the private test client. No
        // sign-in, MFA or laboratory privileges are granted by enrollment.
        return response()->json(['activation_token' => $activation], 201);
    }
}
