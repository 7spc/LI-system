<?php

declare(strict_types=1);

require __DIR__ . '/proof.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'");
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
    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>إعداد المدير</title>'
        . '<h1>إعداد مدير المختبر (تجربة محلية)</h1><button type="button" id="begin">متابعة الإعداد</button>'
        . '<p role="status" id="result"></p><script src="/setup.js" defer></script></html>';
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === '/setup.js') {
    header('Content-Type: text/javascript; charset=UTF-8');
    readfile(__DIR__ . '/setup.js');
    return;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $path !== '/setup/exchange') {
    http_response_code(404);
    return;
}
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'http://' . $host ||
    ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json' ||
    isset($_SERVER['HTTP_COOKIE'])) {
    http_response_code(403);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, 257);
$input = is_string($raw) && strlen($raw) <= 256 ? json_decode($raw, true, 4) : null;
if (!is_array($input) || array_keys($input) !== ['proof'] || !is_string($input['proof'])) {
    http_response_code(400);
    return;
}
try {
    $context = fixtureExchange($input['proof']);
    if ($context === null) {
        http_response_code(403);
        return;
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['setup_context' => $context], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    // Never surface the proof, query, or connection error.
    http_response_code(503);
}
