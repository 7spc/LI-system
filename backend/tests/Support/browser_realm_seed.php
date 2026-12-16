<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Provisioning;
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
[$fixtures, $users] = DB::transaction(function (): array {
    $result = [];
    $users = [];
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
        $users[$realm] = $user;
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

    return [$result, $users];
});
$provisioning = app(Provisioning::class);
$laboratory = $provisioning->create($users['platform']->refresh(), (string) Str::uuid(), 'Synthetic browser lab', $users['organization']->email);
$invitation = DB::table('notification_outbox')->where('organization_id', $laboratory)->firstOrFail();
$payload = json_decode(Crypt::decryptString($invitation->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
$provisioning->accept($users['organization']->refresh(), $laboratory, $payload['token']);
$fixtures['organization']['laboratory'] = $laboratory;

DB::statement('GRANT USAGE ON SCHEMA laboratory_workspace TO li_app');
DB::statement('GRANT EXECUTE ON FUNCTION laboratory_workspace.list_for_actor(text, bigint, bigint, text) TO li_app');

echo json_encode($fixtures, JSON_THROW_ON_ERROR);
