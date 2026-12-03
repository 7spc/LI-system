<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\WebLoginRealm;
use App\Domain\Iam\ScopedRecoveryPilot;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use JsonException;
use LogicException;
use Throwable;

final class ScopedRecoveryWorker
{
    public function __construct(private readonly ScopedRecoveryTokens $tokens) {}

    private function requirePilot(): void
    {
        if (! ScopedRecoveryPilot::enabled()) {
            throw new LogicException('Scoped recovery worker is not activated.');
        }
    }

    /** @return array{email:string,realm:string,token?:string}|null */
    private function payload(string $ciphertext, bool $ready): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($ciphertext), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }
        if (! is_array($data) || ! is_string($data['email'] ?? null) || strlen($data['email']) > 254
            || ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)
            || ! in_array($data['realm'] ?? null, [WebLoginRealm::ORGANIZATION, WebLoginRealm::PLATFORM], true)
            || ($ready && (! is_string($data['token'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $data['token'])))) {
            return null;
        }

        $result = ['email' => $data['email'], 'realm' => $data['realm']];
        if ($ready) {
            $result['token'] = $data['token'];
        }

        return $result;
    }

    /** Prepare token and durable encrypted delivery in one transaction. */
    public function prepareOne(): bool
    {
        $this->requirePilot();

        return app(RecoveryModeFence::class)->scopedOperation(function (): bool {
            $row = DB::table('scoped_recovery_requests')->where('phase', 'queued')
                ->where('available_at', '<=', now())->where('expires_at', '>', now())
                ->orderBy('available_at')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if ($row === null) {
                return false;
            }

            $data = $this->payload($row->encrypted_payload, false);
            $token = $data === null ? null : $this->tokens->issue($data['email'], $data['realm'], Carbon::parse($row->expires_at));
            $query = DB::table('scoped_recovery_requests')->where('id', $row->id);
            if ($data === null || $token === null) {
                $query->delete();
            } else {
                $data['token'] = $token;
                $query->update(['phase' => 'ready', 'encrypted_payload' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR))]);
            }

            return true;
        });
    }

    /** @return array{id:string,lease:string,email:string,realm:string,token:string}|null */
    public function claimOne(): ?array
    {
        $this->requirePilot();

        // A malformed or invalidated row must not block a valid later item.
        // Cap discarded rows per call to avoid an unbounded poison-row scan.
        for ($i = 0; $i < 10; $i++) {
            $result = app(RecoveryModeFence::class)->scopedOperation(function (): array {
                $now = now();
                $row = DB::table('scoped_recovery_requests')->where('phase', 'ready')
                    ->where('available_at', '<=', $now)->where('expires_at', '>', $now)->where('attempts', '<', 5)
                    ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', $now))
                    ->orderBy('available_at')->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
                if ($row === null) {
                    return ['found' => false, 'claim' => null];
                }
                $data = $this->payload($row->encrypted_payload, true);
                $query = DB::table('scoped_recovery_requests')->where('id', $row->id);
                if ($data === null || ! isset($data['token'])
                    || ! $this->tokens->isCurrent($data['email'], $data['realm'], $data['token'])
                    || Carbon::parse($row->expires_at)->lte(now())) {
                    $query->delete();

                    return ['found' => true, 'claim' => null];
                }

                // Start the lease after potentially expensive token validation.
                $lease = (string) Str::uuid();
                $query->update(['lease_id' => $lease, 'lease_until' => now()->addMinute(), 'attempts' => $row->attempts + 1]);

                return ['found' => true, 'claim' => ['id' => $row->id, 'lease' => $lease, 'email' => $data['email'],
                    'realm' => $data['realm'], 'token' => $data['token']]];
            });
            if (! $result['found'] || $result['claim'] !== null) {
                return $result['claim'];
            }
        }

        return null;
    }

    public function finish(string $id, string $lease, bool $delivered): void
    {
        $this->requirePilot();
        app(RecoveryModeFence::class)->scopedOperation(function () use ($id, $lease, $delivered): void {
            $query = DB::table('scoped_recovery_requests')->where('id', $id)->where('lease_id', $lease);
            $row = (clone $query)->lockForUpdate()->first();
            if ($row === null || $row->lease_until === null || Carbon::parse($row->lease_until)->lte(now())
                || Carbon::parse($row->expires_at)->lte(now())) {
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
        $this->requirePilot();
        app(RecoveryModeFence::class)->scopedOperation(function () use ($limit): void {
            $now = now();
            $ids = DB::table('scoped_recovery_requests')
                ->where(fn ($q) => $q->where('expires_at', '<=', $now)->orWhere(fn ($q) => $q->where('attempts', '>=', 5)->where('lease_until', '<=', $now)))
                ->orderBy('expires_at')->limit(max(1, min(100, $limit)))->lock('FOR UPDATE SKIP LOCKED')->pluck('id');
            DB::table('scoped_recovery_requests')->whereIn('id', $ids)->delete();
        });
        $this->tokens->cleanupExpired($limit);
    }

    /** @param array{id:string,lease:string,email:string,realm:string,token:string} $claim */
    public function deliver(array $claim): void
    {
        $this->requirePilot();
        // Re-read the durable claim immediately before dispatch; never trust
        // the caller's copy of recipient, realm or token as delivery authority.
        $data = app(RecoveryModeFence::class)->scopedOperation(function () use ($claim): ?array {
            $row = DB::table('scoped_recovery_requests')->where('id', $claim['id'])
                ->where('phase', 'ready')->where('lease_id', $claim['lease'])
                ->where('lease_until', '>', now())->where('expires_at', '>', now())
                ->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            $data = $this->payload($row->encrypted_payload, true);
            if ($data === null || ! isset($data['token'])
                || ! $this->tokens->isCurrent($data['email'], $data['realm'], $data['token'])) {
                DB::table('scoped_recovery_requests')->where('id', $row->id)->delete();

                return null;
            }

            // Validation may have waited on the identity lock. An expired
            // claim is not entitled to dispatch or erase a successor.
            if (Carbon::parse($row->lease_until)->lte(now()) || Carbon::parse($row->expires_at)->lte(now())) {
                return null;
            }

            return $data;
        });
        if ($data === null || ! isset($data['token'])) {
            return;
        }
        // No real SMTP or externally delivered recovery link in this pilot.
        if (config('mail.mailers.array.transport') !== 'array') {
            throw new LogicException('Synthetic mail transport required.');
        }
        $origin = rtrim((string) config('foundation.frontend_url'), '/');
        $parts = parse_url($origin);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! empty($parts['path'])) {
            throw new LogicException('A fixed HTTPS recovery origin is required.');
        }
        $path = $data['realm'] === WebLoginRealm::PLATFORM ? '/platform/recovery/reset' : '/recovery/reset';
        $url = $origin.$path.'#'.http_build_query(['email' => $data['email'], 'token' => $data['token']], '', '&', PHP_QUERY_RFC3986);
        $delivered = false;
        try {
            Mail::mailer('array')->raw("LI-System password recovery. This test link is not a production service.\n".$url,
                fn ($message) => $message->from('recovery@example.test', 'LI-System')->to($data['email'])->subject('LI-System password recovery'));
            $delivered = true;
        } catch (Throwable) {
            // No exception payload, recipient or token is printed/logged here.
        }
        $this->finish($claim['id'], $claim['lease'], $delivered);
    }
}
