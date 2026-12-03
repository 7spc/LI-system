<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'li_test') {
    throw new RuntimeException('Realm browser fixtures require a disposable test database.');
}
// CI provisions the authoritative mode as the owner before starting the restricted HTTP runtime.
DB::table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
    ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);
$fixtures = DB::transaction(function (): array {
    $result = [];
    foreach (['platform', 'organization', 'platform_totp'] as $realm) {
        $code = bin2hex(random_bytes(16));
        $user = new User;
        $user->email = Str::lower(Str::random(16)).'@example.test';
        $user->password = Hash::make('Synthetic!Password123');
        $user->email_verified_at = now();
        $user->status = 'active';
        $secret = (new Google2FA)->generateSecretKey(32);
        $user->mfa_secret = Crypt::encryptString($secret);
        $user->mfa_confirmed_at = now();
        $user->recovery_codes = $realm === 'platform_totp' ? [] : [hash('sha256', $code)];
        $user->save();
        if (in_array($realm, ['platform', 'platform_totp'], true)) {
            DB::table('platform_role_assignments')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $user->id,
                'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // The authenticator seed belongs only to the disposable browser fixture file.
        $result[$realm] = $realm === 'platform_totp'
            ? ['email' => $user->email, 'authenticator_seed' => $secret]
            : ['email' => $user->email, 'code' => $code];
    }

    return $result;
});
echo json_encode($fixtures, JSON_THROW_ON_ERROR);
