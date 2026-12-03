<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\ScopedRecoveryPilot;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use JsonException;
use LogicException;
use Throwable;

final class LegacyRecoveryQueue
{
    private function requireLegacy(): void
    {
        if (ScopedRecoveryPilot::enabled() || config('foundation.recovery_mode_fence_test_enabled') === true) {
            throw new LogicException('Legacy recovery is paused.');
        }
    }

    public function enqueue(string $email): void
    {
        $this->requireLegacy();
        $email = strtolower($email);
        // Both eligible and ineligible requests take the same insert path.
        // No email or account state is returned to the client.
        $user = User::where('email', $email)->where('status', 'active')->whereNotNull('email_verified_at')
            ->first(['id', 'security_version', 'recovery_generation']);
        $payload = ['email' => $email, 'user_id' => $user?->id,
            'version' => $user === null ? null : (int) $user->security_version,
            'generation' => $user === null ? null : (int) $user->recovery_generation];
        DB::table('recovery_requests')->insert([
            'id' => (string) Str::ulid(),
            'encrypted_email' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'created_at' => now(), 'available_at' => now(),
        ]);
    }

    /** @return array{email:string,user_id:string,version:int,generation:int,token?:string}|null */
    private function payload(string $ciphertext, bool $ready): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($ciphertext), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }
        if (! is_array($data) || ! is_string($data['email'] ?? null) || strlen($data['email']) > 254
            || ! is_string($data['user_id'] ?? null) || ! preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $data['user_id'])
            || ! is_int($data['version'] ?? null) || $data['version'] < 1
            || ! is_int($data['generation'] ?? null) || $data['generation'] < 1
            || ($ready && (! is_string($data['token'] ?? null) || strlen($data['token']) < 1 || strlen($data['token']) > 256))) {
            return null;
        }

        return $data;
    }

    /** @param array{email:string,user_id:string,version:int,generation:int,token?:string} $data */
    private function currentUser(array $data): ?User
    {
        $user = User::whereKey($data['user_id'])->lockForUpdate()->first();

        return $user !== null && $user->email === $data['email'] && $user->status === 'active'
            && $user->email_verified_at !== null && (int) $user->security_version === $data['version']
            && (int) $user->recovery_generation === $data['generation'] ? $user : null;
    }

    /** @phpstan-impure Reads the current time; rechecks can differ. */
    private function fresh(object $row): bool
    {
        return Carbon::parse($row->created_at)->addMinutes(30)->gt(now());
    }

    public function prepareOne(): bool
    {
        $this->requireLegacy();

        return DB::transaction(function (): bool {
            $row = DB::table('recovery_requests')->where('phase', 'queued')
                ->where('attempts', '<', 5)->where('available_at', '<=', now())
                ->where('created_at', '>', now()->subMinutes(30))
                ->orderBy('available_at')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if ($row === null) {
                return false;
            }
            $query = DB::table('recovery_requests')->where('id', $row->id);
            $data = $this->payload($row->encrypted_email, false);
            $user = $data === null ? null : $this->currentUser($data);
            if ($data === null || $user === null || ! $this->fresh($row)
                || Password::getRepository()->recentlyCreatedToken($user)) {
                $query->delete();

                return true;
            }
            // User lock precedes broker token replacement. No network here.
            $data['token'] = Password::createToken($user);
            if (! $this->fresh($row)) {
                Password::deleteToken($user);
                $query->delete();

                return true;
            }
            $query->update(['phase' => 'ready',
                'encrypted_email' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR))]);

            return true;
        });
    }

    /** @return array{id:string,lease:string}|null */
    public function claimOne(): ?array
    {
        $this->requireLegacy();

        return DB::transaction(function (): ?array {
            $row = DB::table('recovery_requests')->where('phase', 'ready')
                ->where('attempts', '<', 5)->where('available_at', '<=', now())
                ->where('created_at', '>', now()->subMinutes(30))
                ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', now()))
                ->orderBy('available_at')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if ($row === null) {
                return null;
            }
            $lease = (string) Str::uuid();
            DB::table('recovery_requests')->where('id', $row->id)->update([
                'lease_id' => $lease, 'lease_until' => now()->addMinute(), 'attempts' => $row->attempts + 1,
            ]);

            return ['id' => $row->id, 'lease' => $lease];
        });
    }

    /** @param array{id:string,lease:string} $claim */
    public function deliver(array $claim): void
    {
        $this->requireLegacy();
        $delivery = DB::transaction(function () use ($claim): ?array {
            $query = DB::table('recovery_requests')->where('id', $claim['id'])->where('lease_id', $claim['lease']);
            $row = (clone $query)->where('phase', 'ready')->where('lease_until', '>', now())->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            $data = $this->payload($row->encrypted_email, true);
            $user = $data === null ? null : $this->currentUser($data);
            if ($data === null || $user === null || ! isset($data['token']) || ! $this->fresh($row)
                || ! Password::tokenExists($user, $data['token'])) {
                $query->delete();

                return null;
            }
            if (Carbon::parse($row->lease_until)->lte(now()) || ! $this->fresh($row)) {
                return null;
            }

            return ['user' => $user, 'token' => $data['token']];
        });
        if ($delivery === null) {
            return;
        }
        // Retain the existing Laravel notification/URL and configured mailer.
        // No account/queue lock is held during external delivery.
        $delivered = false;
        try {
            $delivery['user']->sendPasswordResetNotification($delivery['token']);
            $delivered = true;
        } catch (Throwable) {
            // Do not log recipient, token or exception payload.
        }
        $this->finish($claim, $delivered);
    }

    /** @param array{id:string,lease:string} $claim */
    public function finish(array $claim, bool $delivered): void
    {
        $this->requireLegacy();
        DB::transaction(function () use ($claim, $delivered): void {
            $query = DB::table('recovery_requests')->where('id', $claim['id'])->where('lease_id', $claim['lease']);
            $row = (clone $query)->lockForUpdate()->first();
            if ($row === null || $row->lease_until === null || Carbon::parse($row->lease_until)->lte(now()) || ! $this->fresh($row)) {
                return;
            }
            if ($delivered || $row->attempts >= 5) {
                $query->delete();
            } else {
                $query->update(['lease_id' => null, 'lease_until' => null, 'available_at' => now()->addMinutes(5)]);
            }
        });
    }

    public function cleanup(int $limit): void
    {
        $this->requireLegacy();
        DB::transaction(function () use ($limit): void {
            $ids = DB::table('recovery_requests')->where(fn ($q) => $q
                ->where('created_at', '<=', now()->subMinutes(30))
                ->orWhere(fn ($q) => $q->where('attempts', '>=', 5)
                    ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', now()))))
                ->orderBy('created_at')->orderBy('id')->limit(max(1, min(100, $limit)))
                ->lock('FOR UPDATE SKIP LOCKED')->pluck('id');
            DB::table('recovery_requests')->whereIn('id', $ids)->delete();
        });
    }
}
