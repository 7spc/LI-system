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
$fixtures = DB::transaction(function (): array {
    $result = [];
    foreach (['platform', 'organization'] as $realm) {
        $code = bin2hex(random_bytes(16));
        $user = new User;
        $user->email = Str::lower(Str::random(16)).'@example.test';
        $user->password = Hash::make('Synthetic!Password123');
        $user->email_verified_at = now();
        $user->status = 'active';
        $user->mfa_secret = Crypt::encryptString((new Google2FA)->generateSecretKey(32));
        $user->mfa_confirmed_at = now();
        $user->recovery_codes = [hash('sha256', $code)];
        $user->save();
        if ($realm === 'platform') {
            DB::table('platform_role_assignments')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $user->id,
                'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $result[$realm] = ['email' => $user->email, 'code' => $code];
    }

    return $result;
});
echo json_encode($fixtures, JSON_THROW_ON_ERROR);
