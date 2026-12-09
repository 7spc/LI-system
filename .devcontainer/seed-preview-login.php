<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

if (
    PHP_SAPI !== 'cli'
    || stream_isatty(STDOUT)
    || getenv('LI_CODESPACE_FIXTURE') !== '1'
    || getenv('APP_ENV') !== 'testing'
    || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_PORT') !== '55437'
    || getenv('DB_DATABASE') !== 'li_codespaces_fixture'
    || getenv('DB_USERNAME') !== 'li_fixture_owner'
) {
    throw new RuntimeException('This script is restricted to the isolated Codespaces fixture.');
}

require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = DB::connection();
if (
    ! $app->environment('testing')
    || $connection->getDatabaseName() !== 'li_codespaces_fixture'
    || $connection->selectOne('SELECT current_user AS role')->role !== 'li_fixture_owner'
) {
    throw new RuntimeException('Unexpected fixture database or role.');
}

$fixture = DB::transaction(function (): array {
    if (User::query()->exists()) {
        throw new RuntimeException('Refusing to seed a non-empty preview database.');
    }

    DB::table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'separated')
        ->update(['mode' => 'separated', 'epoch' => DB::raw('epoch + 1')]);

    $password = bin2hex(random_bytes(24));
    $authenticator = new Google2FA;
    $secret = $authenticator->generateSecretKey(32);

    $user = new User;
    $user->email = 'demo-'.bin2hex(random_bytes(8)).'@example.test';
    $user->password = Hash::make($password);
    $user->email_verified_at = now();
    $user->status = 'active';
    $user->mfa_secret = Crypt::encryptString($secret);
    $user->mfa_confirmed_at = now();
    $user->recovery_codes = [];
    $user->save();

    DB::table('platform_role_assignments')->insert([
        'id' => (string) Str::ulid(),
        'user_id' => $user->id,
        'role_key' => 'super_admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['email' => $user->email, 'password' => $password, 'authenticator_seed' => $secret];
});

// The caller must redirect this only to a private, disposable file.
echo json_encode($fixture, JSON_THROW_ON_ERROR), PHP_EOL;
