<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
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

function fixtureLab(Connection $db, string $org, string $status): string
{
    $role = (string) Str::ulid();
    $db->table('organizations')->insert(['id' => $org, 'type' => 'laboratory', 'display_name' => 'Synthetic lab',
        'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    $db->table('organization_modules')->insert(['organization_id' => $org, 'module_key' => 'laboratory', 'status' => 'enabled']);
    $db->table('roles')->insert(['organization_id' => $org, 'id' => $role, 'key' => 'organization_admin', 'delegable' => false]);
    foreach (['organization.read', 'staff.invite', 'staff.revoke'] as $permission) {
        $db->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => $permission]);
    }

    return $role;
}

$mode = $argv[1] ?? '';
if ($mode === 'manager') {
    $result = $db->transaction(static function () use ($db): array {
        $password = 'Synthetic!'.bin2hex(random_bytes(20));
        $recovery = bin2hex(random_bytes(16));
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

        $first = (string) Str::ulid();
        $role = fixtureLab($db, $first, 'active');
        $member = (string) Str::ulid();
        $db->table('organization_memberships')->insert([
            'id' => $member, 'organization_id' => $first, 'user_id' => $user->id, 'status' => 'active',
        ]);
        $db->table('role_assignments')->insert([
            'id' => (string) Str::ulid(), 'organization_id' => $first, 'membership_id' => $member,
            'role_id' => $role, 'module_key' => 'laboratory', 'granted_by_user_id' => $user->id,
        ]);
        $db->table('lab_registration.fixture_subscription_starts')->insert([
            'organization_id' => $first, 'membership_id' => $member,
            'tier' => 'silver', 'term' => 'monthly', 'started_at' => now()->subMonth(),
        ]);

        return ['email' => $user->email, 'password' => $password, 'recovery' => $recovery,
            'seed' => $secret, 'id' => $user->id, 'first' => $first];
    });
} elseif ($mode === 'prepare') {
    $case = trim(stream_get_contents(STDIN));
    $result = $db->transaction(static function () use ($db, $case): ?array {
        $subject = $db->table('lab_registration.approval_cases')->where('application_id', $case)
            ->whereNotNull('existing_manager_id')->lockForUpdate()->first();
        $approved = $db->table('lab_registration.current_reviewed_approvals')->where('application_id', $case)->first();
        if ($subject === null || $approved === null
            || $db->table('lab_registration.fixture_manager_setup')->where('application_id', $case)->exists()) {
            return null;
        }

        fixtureLab($db, $subject->target_organization_id, 'pending_activation');
        $token = bin2hex(random_bytes(32));
        $db->table('lab_registration.fixture_manager_setup')->insert([
            'application_id' => $case, 'approval_revision' => $approved->approval_revision,
            'digest' => hash('sha256', $token), 'expires_at' => now()->addMinutes(20),
        ]);

        return ['token' => $token, 'target' => $subject->target_organization_id];
    });
} elseif ($mode === 'prepare-new') {
    $case = trim(stream_get_contents(STDIN));
    $result = $db->transaction(static function () use ($db, $case): ?array {
        $subject = $db->table('lab_registration.approval_cases')->where('application_id', $case)
            ->whereNull('existing_manager_id')->lockForUpdate()->first();
        $approved = $db->table('lab_registration.current_reviewed_approvals')->where('application_id', $case)->first();
        $contact = $db->table('lab_registration.initial_email_recipients')->where('application_id', $case)
            ->value('encrypted_recipient');
        if ($subject === null || $approved === null || ! is_string($contact)
            || $db->table('lab_registration.fixture_new_manager_enrollment')->where('application_id', $case)->exists()) {
            return null;
        }
        $data = json_decode(Crypt::decryptString($contact), true, 8, JSON_THROW_ON_ERROR);
        if (! is_array($data) || ($data[0] ?? null) !== 'initial-intake-recipient:v1' || ($data[1] ?? null) !== $case
            || ! is_string($data[2] ?? null) || ! str_ends_with(strtolower($data[2]), '@example.test')) {
            return null;
        }

        fixtureLab($db, $subject->target_organization_id, 'pending_activation');
        $token = bin2hex(random_bytes(32));
        $email = strtolower($data[2]);
        $db->table('lab_registration.fixture_new_manager_enrollment')->insert([
            'application_id' => $case, 'approval_revision' => $approved->approval_revision,
            'recipient_key' => hash_hmac('sha256', 'fixture-new-manager:'.$email, (string) config('app.key')),
            'link_digest' => hash('sha256', $token), 'expires_at' => now()->addMinutes(20),
        ]);

        return ['email' => $email, 'token' => $token, 'target' => $subject->target_organization_id];
    });
} else {
    throw new LogicException('Unknown fixture operation.');
}
echo json_encode($result, JSON_THROW_ON_ERROR);
