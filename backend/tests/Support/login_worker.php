<?php

use App\Http\Controllers\AuthController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Separate PHP process for the real login/reset race regression, synthetic data only.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$data = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$request = Request::create('/api/v1/auth/login', 'POST', $data);
$request->setLaravelSession($app['session']->driver());
$request->session()->start();
try {
    $response = (new AuthController)->login($request);
    echo $response->getStatusCode();
} catch (HttpException $e) {
    echo $e->getStatusCode();
}
