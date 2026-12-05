<?php
declare(strict_types=1);

use App\Models\User;
use App\Services\InvitationDelivery;
use App\Services\Provisioning;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LiSystem\Domain\Iam\LaravelTenantTransaction;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function required(bool $ok, string $failure): void {
    if (!$ok) throw new LogicException($failure);
}

try {
    required(app()->environment('staging') && getenv('GITHUB_ACTIONS') === 'true'
        && DB::connection()->getDatabaseName() === 'li_test'
        && config('database.connections.pgsql.host') === '127.0.0.1'
        && config('database.connections.pgsql.username') === 'li_app'
        && config('mail.default') === 'smtp' && config('mail.mailers.smtp.host') === 'smtp.postmarkapp.com'
        && config('mail.invitation_postmark_metadata') === true, 'Isolated staging configuration required.');
    $secret = getenv('SANDBOX_TOKEN');
    required(is_string($secret) && $secret !== '', 'Sandbox credential is missing.');
    $client = Http::withHeaders(['X-Postmark-Server-Token' => $secret])->acceptJson()->timeout(12)->withoutRedirecting();
    $server = $client->get('https://api.postmarkapp.com/server');
    required($server->successful() && $server->json('DeliveryType') === 'Sandbox'
        && (int) $server->json('ID') === 21355188, 'Sandbox identity could not be proven; no send attempted.');
    required($server->json('TrackOpens') === false && $server->json('TrackLinks') === 'None',
        'Sandbox tracking is not off; no send attempted.');
    fwrite(STDOUT, "PASS: verified isolated Postmark Sandbox and tracking disabled.\n");

    config(['mail.mailers.smtp.require_tls' => true]);
    $owner = config('database.connections.pgsql');
    $owner['username'] = getenv('TEST_OWNER_USERNAME');
    $owner['password'] = getenv('TEST_OWNER_PASSWORD');
    config(['database.connections.owner' => $owner]);
    $actor = new User;
    $actor->setConnection('owner');
    $actor->email = 'sandbox-owner-'.Str::lower(Str::random(12)).'@example.test';
    $actor->password = Hash::make(bin2hex(random_bytes(28)));
    $actor->email_verified_at = now();
    $actor->status = 'active';
    $actor->save();
    DB::connection('owner')->table('platform_role_assignments')->insert([
        'id' => (string) Str::ulid(), 'user_id' => $actor->id, 'role_key' => 'super_admin',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $actor = User::query()->findOrFail($actor->id);
    $recipient = 'test@blackhole.postmarkapp.com';
    required(filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false, 'Invalid approved Sandbox recipient.');
    $org = app(Provisioning::class)->create($actor, (string) Str::uuid(), 'Sandbox smoke only', $recipient);

    $transportAcknowledged = false;
    app('events')->listen(MessageSent::class, static function () use (&$transportAcknowledged): void {
        $transportAcknowledged = true;
        throw new RuntimeException('Synthetic interruption after provider acceptance.');
    });
    $delivery = app(InvitationDelivery::class);
    required($delivery->deliverOne($org) === 'uncertain' && $transportAcknowledged,
        'Worker did not observe confirmed Sandbox SMTP acceptance; no retry attempted.');
    required($delivery->deliverOne($org) === null, 'Worker did not retain the hold.');
    $row = (new LaravelTenantTransaction(DB::connection()))->run($org, static fn ($db) => $db->table('notification_outbox')
        ->where('organization_id', $org)->first(['delivery_reference','delivery_started_at','sent_at','attempts']));
    required($row !== null && $row->delivery_started_at !== null && $row->sent_at === null && (int) $row->attempts === 1
        && is_string($row->delivery_reference) && preg_match('/\A[a-f0-9]{32}\z/', $row->delivery_reference) === 1,
        'Expected one held application delivery.');
    fwrite(STDOUT, "PASS: one SMTP acceptance followed by a held local acknowledgement; no retry.\n");

    for ($i = 0; $i < 8; $i++) {
        $found = $client->get('https://api.postmarkapp.com/messages/outbound', [
            'count' => 2, 'offset' => 0, 'metadata_li-delivery-ref' => $row->delivery_reference,
        ]);
        required($found->successful(), 'Postmark search failed; no resend attempted.');
        $matched = (int) $found->json('TotalCount');
        required($matched <= 1, 'Unexpected duplicate in Sandbox; no resend attempted.');
        $metadata = $found->json('Messages.0.Metadata');
        if ($matched === 1 && is_array($metadata) && ($metadata['li-delivery-ref'] ?? null) === $row->delivery_reference) {
            fwrite(STDOUT, "PASS: provider lookup matched the application tracking reference once.\n");
            exit(0);
        }
        sleep(3);
    }
    throw new LogicException('Sandbox history did not confirm the tracking reference; no resend attempted.');
} catch (Throwable $e) {
    // Never log exceptions that could include headers, credentials, addresses, or test URLs.
    fwrite(STDERR, $e instanceof LogicException ? $e->getMessage()."\n" : "Sandbox rehearsal failed at a guarded application or provider step.\n");
    exit(1);
}
