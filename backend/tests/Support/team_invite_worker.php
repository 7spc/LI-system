<?php

declare(strict_types=1);

use App\Domain\Iam\LaboratoryTeam;
use App\Domain\Iam\WebLoginRealm;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'li_test'
    || DB::connection()->getConfig('host') !== '127.0.0.1'
    || DB::selectOne('select current_user as actor')->actor !== 'li_app') {
    throw new RuntimeException('Expected the restricted loopback test role.');
}
[$actor, $org] = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$user = User::findOrFail($actor);
$request = Request::create('http://127.0.0.1/', 'POST');
$request->setUserResolver(static fn () => $user);
$request->setLaravelSession($app['session']->driver());
$request->session()->start();
$request->session()->put([
    'web_login_epoch' => WebLoginRealm::currentEpoch(), 'web_login_realm' => WebLoginRealm::ORGANIZATION,
    'mfa_verified' => true, 'step_up_at' => time(), 'authenticated_at' => time(),
]);
try {
    app(LaboratoryTeam::class)->invite($request, $org, 'race@example.test', 0);
    echo '201';
} catch (HttpExceptionInterface $failure) {
    echo $failure->getStatusCode();
}
