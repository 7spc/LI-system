<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use App\Domain\Iam\WebLoginRealm;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class NewManagerActivation
{
    public function available(Connection $primary, string $digest): bool
    {
        return WebLoginRealm::enabled() && $primary->selectOne(
            'SELECT EXISTS (SELECT 1 FROM lab_registration.lock_new_manager_activation(?)) AS available', [$digest], false
        )?->available === true;
    }

    /** @return list<string> */
    public function activate(Connection $primary, string $digest, string $code): array
    {
        abort_unless(app()->environment('local', 'testing') && config('mail.default') === 'array'
            && config('laboratory_manager_setup.activation_enabled') === true && WebLoginRealm::enabled()
            && $primary->getDriverName() === 'pgsql' && $primary->getConfig('host') === '127.0.0.1'
            && $primary->getConfig('username') === 'li_app', 404);

        return $primary->transaction(function () use ($primary, $digest, $code): array {
            $approval = $this->approval($primary, $digest);
            abort_if($approval === null, 409);
            $data = json_decode(Crypt::decryptString($approval->sealed_recipient), true, 8, JSON_THROW_ON_ERROR);
            abort_unless(is_array($data) && ($data[0] ?? null) === 'initial-intake-recipient:v1'
                && ($data[1] ?? null) === $approval->case_ref && is_string($data[2] ?? null), 409);
            $email = strtolower($data[2]);
            abort_unless(strlen($email) <= 254 && str_ends_with($email, '@example.test')
                && filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 409);

            $step = (new Google2FA)->verifyKeyNewer(Crypt::decryptString($approval->factor_ciphertext),
                $code, (int) $approval->enrollment_step, 1);
            abort_unless(is_int($step), 422, 'Use a new code from your authenticator.');

            // No input can name a tenant. The transaction cannot enter with
            // another scope, and its one scope ends at rollback or commit.
            $scope = $primary->selectOne("SELECT nullif(current_setting('li.organization_id', true), '') AS tenant", [], false);
            abort_unless($scope?->tenant === null, 409);
            $tenant = $approval->target_id;
            $primary->selectOne("SELECT set_config('li.organization_id', ?, true)", [$tenant], false);
            abort_if($primary->table('organizations')->where('id', $tenant)->exists()
                || $primary->table('users')->where('email', $email)->exists(), 409);

            $actor = (string) Str::ulid();
            $membership = (string) Str::ulid();
            $at = now();
            $times = ['created_at' => $at, 'updated_at' => $at];
            $codes = array_map(static fn (): string => bin2hex(random_bytes(16)), range(1, 8));
            $primary->table('users')->insert($times + [
                'id' => $actor, 'email' => $email, 'password' => $approval->credential_hash, 'email_verified_at' => $at,
            ]);
            $primary->table('users')->where('id', $actor)->update([
                'mfa_secret' => $approval->factor_ciphertext, 'mfa_confirmed_at' => $at, 'mfa_last_step' => $step,
                'recovery_codes' => json_encode(array_map(static fn (string $code): string => hash('sha256', $code), $codes), JSON_THROW_ON_ERROR),
            ]);
            $primary->table('organizations')->insert($times + [
                'id' => $tenant, 'type' => 'laboratory', 'display_name' => 'مختبر تجريبي', 'status' => 'active',
            ]);
            $primary->table('organization_modules')->insert($times + [
                'organization_id' => $tenant, 'module_key' => 'laboratory', 'status' => 'enabled',
            ]);
            $primary->table('organization_memberships')->insert($times + [
                'id' => $membership, 'organization_id' => $tenant, 'user_id' => $actor, 'status' => 'active',
            ]);
            foreach (['organization_admin' => ['organization.read', 'staff.invite', 'staff.revoke'], 'staff' => ['organization.read']] as $key => $permissions) {
                $role = (string) Str::ulid();
                $primary->table('roles')->insert($times + [
                    'id' => $role, 'organization_id' => $tenant, 'key' => $key, 'delegable' => $key === 'staff',
                ]);
                foreach ($permissions as $permission) {
                    $primary->table('role_permissions')->insert(['role_id' => $role, 'permission_key' => $permission]);
                }
                if ($key === 'organization_admin') {
                    $primary->table('role_assignments')->insert($times + [
                        'id' => (string) Str::ulid(), 'organization_id' => $tenant, 'membership_id' => $membership,
                        'role_id' => $role, 'module_key' => 'laboratory', 'granted_by_user_id' => $approval->reviewer,
                    ]);
                }
            }
            $record = $primary->selectOne('SELECT lab_registration.record_new_manager_activation(?, ?, ?, ?, ?) AS recorded',
                [$digest, $membership, $actor, $step, strtoupper((string) Str::ulid())], false);
            abort_unless($record?->recorded === true, 409);

            return $codes;
        });
    }

    private function approval(Connection $primary, string $digest): ?object
    {
        return $primary->selectOne('SELECT * FROM lab_registration.lock_new_manager_activation(?)', [$digest], false);
    }
}
