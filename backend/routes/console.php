<?php

use App\Domain\Iam\ScopedRecoveryPilot;
use App\Models\User;
use App\Services\Audit;
use App\Services\ScopedRecoveryWorker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use LiSystem\Domain\Iam\LaravelTenantTransaction;

Artisan::command('identity:bootstrap {email}', function (): int {
    if (DB::table('platform_role_assignments')->where('role_key', 'super_admin')->exists()) {
        $this->error('Bootstrap already completed; use the reviewed recovery process.');

        return 1;
    }
    $email = strtolower($this->argument('email'));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $this->error('Invalid email.');

        return 1;
    }
    $password = $this->secret('Password (12+ characters, mixed case, number and symbol)');
    $confirmation = $this->secret('Confirm password');
    $v = validator(['password' => $password, 'password_confirmation' => $confirmation], ['password' => ['required', 'confirmed', 'max:1024', Illuminate\Validation\Rules\Password::min(12)->mixedCase()->numbers()->symbols()]]);
    if ($v->fails()) {
        $this->error('Password policy not met.');

        return 1;
    }
    if (! $this->confirm('Have you independently verified this operator and their email ownership?', false)) {
        return 1;
    }
    DB::transaction(function () use ($email, $password): void {
        DB::select('SELECT pg_advisory_xact_lock(872431001)');
        if (DB::table('platform_role_assignments')->where('role_key', 'super_admin')->exists()) {
            throw new RuntimeException('Bootstrap already completed.');
        }
        $u = new User;
        $u->email = $email;
        $u->password = Hash::make($password);
        $u->email_verified_at = now();
        $u->status = 'active';
        $u->save();
        DB::table('platform_role_assignments')->insert(['id' => (string) Str::ulid(), 'user_id' => $u->id, 'role_key' => 'super_admin', 'created_at' => now(), 'updated_at' => now()]);
        Audit::record('platform.bootstrap', $u->id);
    });
    $this->info('Operator created. MFA enrollment is required before administrative access.');

    return 0;
})->purpose('One-time operator provisioning using separate trusted database credentials');

Artisan::command('identity:deliver-recovery {--limit=50}', function (): int {
    if (ScopedRecoveryPilot::enabled() || config('foundation.recovery_mode_fence_test_enabled') === true) {
        $this->error('Legacy recovery delivery is paused during scoped recovery testing.');

        return 1;
    }
    $limit = max(1, min(100, (int) $this->option('limit')));
    for ($i = 0; $i < $limit; $i++) {
        $processed = DB::transaction(function (): bool {
            $row = DB::table('recovery_requests')->where('available_at', '<=', now())->where('attempts', '<', 5)->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if (! $row) {
                return false;
            }
            try {
                $email = Crypt::decryptString($row->encrypted_email);
                // Unknown, inactive and unverified accounts are discarded
                // without issuing a token or exposing eligibility to HTTP.
                if (User::where('email', $email)->where('status', 'active')->whereNotNull('email_verified_at')->exists()) {
                    Password::sendResetLink(['email' => $email, 'status' => 'active',
                        static fn ($query) => $query->whereNotNull('email_verified_at')]);
                }
                DB::table('recovery_requests')->where('id', $row->id)->delete();
            } catch (Throwable) {
                DB::table('recovery_requests')->where('id', $row->id)->update(['attempts' => $row->attempts + 1, 'available_at' => now()->addMinutes(5)]);
                $this->error('Recovery delivery failed; inspect transport health without logging payloads.');
            }

            return true;
        });
        if (! $processed) {
            break;
        }
    }

    return 0;
})->purpose('Deliver bounded asynchronous password recovery requests');

Artisan::command('identity:deliver-invitations {organization} {--limit=50}', function (): int {
    $org = $this->argument('organization');
    $limit = max(1, min(100, (int) $this->option('limit')));
    (new LaravelTenantTransaction(DB::connection()))->run($org, function () use ($org, $limit): void {
        $rows = DB::table('notification_outbox')->where('organization_id', $org)->whereNull('sent_at')->where('available_at', '<=', now())->where('attempts', '<', 5)->orderBy('id')->limit($limit)->lock('FOR UPDATE SKIP LOCKED')->get();
        foreach ($rows as $row) {
            try {
                $data = json_decode(Crypt::decryptString($row->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
                $url = rtrim((string) config('foundation.frontend_url'), '/').'/invitation#'.http_build_query(['organization_id' => $data['organization'], 'token' => $data['token']]);
                Mail::raw("You have been invited to LI-System. This link expires in 24 hours.\n".$url, fn ($message) => $message->to($data['email'])->subject('LI-System invitation'));
                DB::table('notification_outbox')->where('id', $row->id)->update(['sent_at' => now(), 'encrypted_payload' => Crypt::encryptString('{}'), 'updated_at' => now()]);
            } catch (Throwable) {
                DB::table('notification_outbox')->where('id', $row->id)->update(['attempts' => $row->attempts + 1, 'available_at' => now()->addMinutes(5), 'updated_at' => now()]);
                $this->error('Invitation delivery failed; retry retained.');
            }
        }
    });

    return 0;
})->purpose('Deliver tenant-scoped encrypted invitation outbox; at-least-once delivery');

Artisan::command('identity:deliver-scoped-recovery {--limit=50}', function (): int {
    if (! ScopedRecoveryPilot::enabled()) {
        $this->error('Scoped recovery pilot is disabled.');

        return 1;
    }
    $worker = app(ScopedRecoveryWorker::class);
    $limit = max(1, min(100, (int) $this->option('limit')));
    $worker->cleanup($limit);
    for ($i = 0; $i < $limit; $i++) {
        if (! $worker->prepareOne()) {
            break;
        }
    }
    for ($i = 0; $i < $limit; $i++) {
        $claim = $worker->claimOne();
        if ($claim === null) {
            break;
        }
        $worker->deliver($claim);
    }

    return 0;
})->purpose('Process scoped recovery using synthetic array mail only');
