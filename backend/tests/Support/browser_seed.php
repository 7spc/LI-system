<?php

use App\Models\User;
use App\Services\Provisioning;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'li_test') {
    throw new RuntimeException('Browser fixtures require a disposable test database.');
}
// CI provisions the authoritative mode as the owner before starting the restricted HTTP runtime.
DB::table('web_login_mode_state')->where('id', 1)->where('mode', '<>', 'legacy')
    ->update(['mode' => 'legacy', 'epoch' => DB::raw('epoch + 1')]);
$u = new User;
$u->email = Str::lower(Str::random(16)).'@example.test';
$u->password = Hash::make('Synthetic!Password123');
$u->status = 'active';
$u->security_version = 1;
$u->email_verified_at = now();
$u->save();
DB::table('platform_role_assignments')->insert(['id' => (string) Str::ulid(), 'user_id' => $u->id, 'role_key' => 'super_admin']);
$email = Str::lower(Str::random(16)).'@example.test';
$u->refresh(); // Platform grant advances the security version.
$org = app(Provisioning::class)->create($u, (string) Str::uuid(), 'Browser synthetic lab', $email);
$row = DB::table('notification_outbox')->where('organization_id', $org)->first();
$payload = json_decode(Crypt::decryptString($row->encrypted_payload), true);
echo json_encode(['organization_id' => $org, 'token' => $payload['token'], 'email' => $email]);
