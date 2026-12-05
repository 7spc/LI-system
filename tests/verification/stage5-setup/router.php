<?php

declare(strict_types=1);

require __DIR__ . '/proof.php';
require __DIR__ . '/enrollment.php';
require __DIR__ . '/activation.php';
require __DIR__ . '/existing-manager.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
header('X-Content-Type-Options: nosniff');
$host = getenv('LI_SETUP_FIXTURE_HOST');
$path = $_SERVER['REQUEST_URI'] ?? '';
if (PHP_SAPI !== 'cli-server' || getenv('LI_SETUP_FIXTURE') !== '1' ||
    $host === false || preg_match('/\A127\.0\.0\.1:[0-9]{4,5}\z/D', $host) !== 1 ||
    ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || ($_SERVER['HTTP_HOST'] ?? '') !== $host) {
    http_response_code(404);
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === '/setup') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile(__DIR__ . '/setup.html');
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === '/setup.js') {
    header('Content-Type: text/javascript; charset=UTF-8');
    readfile(__DIR__ . '/setup.js');
    return;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($path, ['/setup/exchange', '/setup/password', '/setup/factor', '/setup/activate', '/setup/existing/activate'], true)) {
    http_response_code(404);
    return;
}
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'http://' . $host ||
    ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json' ||
    isset($_SERVER['HTTP_COOKIE'])) {
    http_response_code(403);
    return;
}
$limit = $path === '/setup/exchange' ? 256 : 1024;
$raw = file_get_contents('php://input', false, null, 0, $limit + 1);
$input = is_string($raw) && strlen($raw) <= $limit ? json_decode($raw, true, 4) : null;
$fields = match ($path) {
    '/setup/exchange' => ['proof'],
    '/setup/password' => ['context', 'password'],
    '/setup/factor' => ['context', 'code'],
    '/setup/activate' => ['context'],
    '/setup/existing/activate' => ['application', 'code'],
};
if (!is_array($input) || count($input) !== count($fields)) {
    http_response_code(400);
    return;
}
foreach ($fields as $field) {
    if (!isset($input[$field]) || !is_string($input[$field])) {
        http_response_code(400);
        return;
    }
}
try {
    $result = match ($path) {
        '/setup/exchange' => ['setup_context' => fixtureExchange($input['proof'])],
        '/setup/password' => ['authenticator_key' => fixturePassword($input['context'], $input['password'])],
        '/setup/factor' => ['setup_verified' => fixtureFactor($input['context'], $input['code'])],
        '/setup/activate' => ['activation' => fixtureActivate($input['context'])],
        '/setup/existing/activate' => ['activation' => fixtureActivateExisting(
            $_SERVER['HTTP_AUTHORIZATION'] ?? '', $input['application'], $input['code'],
        )],
    };
    if (!reset($result)) {
        http_response_code(403);
        return;
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    // Never surface credential, query, or connection error details.
    http_response_code(503);
}
