<?php

declare(strict_types=1);

use App\Services\LegacyRecoveryQueue;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

require __DIR__.'/../../../backend/vendor/autoload.php';
$app = require __DIR__.'/../../../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
$origin = 'http://127.0.0.1:8090';
if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || $db->getDatabaseName() !== 'li_browser_pilot_test'
    || $db->getConfig('host') !== '127.0.0.1' || $db->selectOne('SELECT current_user AS actor')->actor !== 'li_app'
    || config('mail.default') !== 'array' || config('foundation.frontend_url') !== $origin) {
    throw new RuntimeException('Recovery capture requires the localhost test sandbox.');
}
$box = Mail::mailer('array')->getSymfonyTransport();
if (! $box instanceof ArrayTransport) {
    throw new RuntimeException('In-memory transport required.');
}
$queue = app(LegacyRecoveryQueue::class);
$queue->cleanup(10);
for ($i=0; $i<5 && $queue->prepareOne(); $i++) {
    // Bound each private mailbox refresh.
}
for ($i=0; $i<5 && ($claim=$queue->claimOne()) !== null; $i++) {
    $queue->deliver($claim);
}
$items = [];
foreach ($box->messages() as $sent) {
    $message = $sent->getOriginalMessage();
    if (! $message instanceof Email || count($message->getTo()) !== 1) {
        continue;
    }
    $email = $message->getTo()[0]->getAddress();
    if (! str_ends_with($email,'@example.test')) {
        continue;
    }
    $body = html_entity_decode((string) $message->getHtmlBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (! preg_match('~'.preg_quote($origin,'~').'/reset-password#token=([a-f0-9]{64})&email=([A-Za-z0-9._%+-]+)~', $body, $match)
        || urldecode($match[2]) !== $email) {
        continue;
    }
    $items[] = ['email'=>$email, 'url'=>$match[0]];
}
echo json_encode(['items'=>$items], JSON_THROW_ON_ERROR);
