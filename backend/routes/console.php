<?php

use App\Domain\Iam\ScopedRecoveryPilot;
use App\Models\User;
use App\Services\Audit;
use App\Services\InvitationDelivery;
use App\Services\ScopedRecoveryWorker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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
    $queue = app(\App\Services\LegacyRecoveryQueue::class);
    $queue->cleanup($limit);
    for ($i = 0; $i < $limit; $i++) {
        if (! $queue->prepareOne()) {
            break;
        }
    }
    for ($i = 0; $i < $limit; $i++) {
        $claim = $queue->claimOne();
        if ($claim === null) {
            break;
        }
        $queue->deliver($claim);
    }

    return 0;
})->purpose('Deliver bounded asynchronous password recovery requests');

Artisan::command('identity:deliver-invitations {organization} {--limit=50}', function (): int {
    $org = $this->argument('organization');
    $limit = max(1, min(100, (int) $this->option('limit')));
    $worker = app(InvitationDelivery::class);
    if ($worker->hasUnresolvedDelivery($org)) {
        $this->warn('Unresolved invitation delivery requires operator reconciliation.');
    }
    for ($i = 0; $i < $limit; $i++) {
        $outcome = $worker->deliverOne($org);
        if ($outcome === null) {
            break;
        }
        match ($outcome) {
            'uncertain' => $this->warn('Invitation delivery could not be confirmed; automatic retry suppressed.'),
            'exhausted' => $this->warn('Invitation delivery attempts exhausted before transport.'),
            'retry' => $this->warn('Invitation not sent; retry retained.'),
            default => null,
        };
    }

    return 0;
})->purpose('Deliver tenant-scoped invitation mail; hold unresolved attempts for review');

Artisan::command('identity:review-invitation-deliveries {organization} {--limit=50} {--after= : Opaque cursor from the previous page}', function (): int {
    $org = (string) $this->argument('organization');
    if (!preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $org)) {
        $this->error('Invalid organization identifier.');

        return 1;
    }
    $after = $this->option('after');
    try {
        $report = app(InvitationDelivery::class)->unresolvedReport($org, (int) $this->option('limit'), is_string($after) ? $after : null);
    } catch (\InvalidArgumentException) {
        $this->error('Invalid invitation report cursor.');

        return 1;
    }
    if ($report['rows'] === []) {
        $this->info($after === null ? 'No held invitation deliveries older than one minute.' : 'No additional held invitation deliveries.');
    } else {
        $this->table(['Delivery reference', 'Started at', 'Attempts'], $report['rows']);
        if ($report['next_cursor'] !== null) {
            $this->warn('Additional held deliveries exist; use --after for the next page.');
            $this->line('Next cursor: '.$report['next_cursor']);
        }
    }

    return 0;
})->purpose('List held invitation delivery references for one organization without changing state');

Artisan::command('identity:close-invitation-hold {organization} {reference}', function (): int {
    if (!InvitationDelivery::closureEnabled()) {
        $this->error('Invitation hold closure is disabled in this environment.');

        return 1;
    }
    if (!$this->input->isInteractive()
        || !$this->confirm('Close this terminal invitation hold without claiming delivery or resending?', false)) {
        return 1;
    }

    if (!app(InvitationDelivery::class)->closeTerminalHold((string) $this->argument('organization'), (string) $this->argument('reference'))) {
        $this->error('No eligible terminal invitation hold was found.');

        return 1;
    }
    $this->info('Invitation hold closed and audited. No mail was sent.');

    return 0;
})->purpose('Close an expired, revoked or consumed invitation hold in opted-in staging only');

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

Artisan::command('registration:mail-config', function (): int {
    $this->line('Resend SMTP · '.(config('mail.registration_enabled') === true ? 'dispatch requested' : 'dispatch disabled'));
    $missing = \App\Domain\Registration\RegistrationMail::missing();
    $this->line($missing ? 'Review settings '.implode(', ', $missing) : 'Configuration present. Connectivity and sender unverified.');
    return $missing ? 1 : 0;
})->purpose('Inspect Resend registration settings without sending or printing credentials');

Artisan::command('registration:notice {case}', function (): int {
    try {
        $result = \App\Domain\Registration\RegistrationMail::dispatch((string)$this->argument('case'));
    } catch (Throwable) {
        $result = 'blocked-or-uncertain';
    }
    $this->line($result);
    return in_array($result,['accepted','skipped'],true) ? 0 : 1;
})->purpose('Deliver one eligible notice from authoritative registration state');
