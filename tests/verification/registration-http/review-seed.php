<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

$backend = dirname(__DIR__, 3).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || $db->getDatabaseName() !== 'li_test'
    || $db->selectOne('SELECT current_user AS name')->name !== 'fixture_admin'
    || $db->getConfig('host') !== '127.0.0.1') {
    throw new LogicException('Use only the disposable registration fixture.');
}
$fixture = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$id = static fn () => (string) Str::ulid();
foreach (['clear' => 'different-number', 'held' => 'same-number', 'matching' => 'same-number', 'cancel' => 'cancel-number', 'new' => 'new-number'] as $kind => $number) {
    $db->table('lab_registration.fixture_evidence_source')->insert([
        'application_id' => $fixture[$kind], 'issuer' => 'Synthetic Office', 'licence_number' => $number,
        'licence_ref' => $id(), 'authority_ref' => $id(), 'duplicate_ref' => $id(),
    ]);
}

$result = [];
foreach (['clear', 'held', 'revoked', 'ordinary', 'stale', 'rollback', 'cancel', 'new'] as $kind) {
    $recovery = bin2hex(random_bytes(16));
    $password = 'Synthetic!'.bin2hex(random_bytes(20));
    $secret = (new Google2FA)->generateSecretKey(32);
    $user = new User;
    $user->email = strtolower(Str::random(16)).'@example.test';
    $user->password = Hash::make($password);
    $user->email_verified_at = now();
    $user->status = 'active';
    $user->mfa_secret = Crypt::encryptString($secret);
    $user->mfa_confirmed_at = now();
    $user->recovery_codes = [hash('sha256', $recovery)];
    $user->save();
    if ($kind !== 'ordinary') {
        $db->table('platform_role_assignments')->insert([
            'id' => $id(), 'user_id' => $user->id, 'role_key' => 'super_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $result[$kind] = ['email' => $user->email, 'password' => $password, 'recovery' => $recovery, 'seed' => $secret, 'id' => $user->id];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
