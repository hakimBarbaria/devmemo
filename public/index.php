<?php
require __DIR__ . '/../src/observability.php';
obs_start();

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');

require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/memos.php';
require __DIR__ . '/../src/view.php';
require __DIR__ . '/../src/api.php';
require __DIR__ . '/../src/web.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';
$isApi = str_starts_with($path, '/api/');

try {
    if ($path === '/health') {
        db();
        json_out(['status' => 'ok']);
    }
    if ($path === '/metrics') {
        metrics_out();
    }
    $isApi ? api($method, substr($path, 4)) : web($method, $path);
} catch (Throwable $t) {
    log_json('error', 'unhandled exception', ['path' => $path, 'error' => $t->getMessage()]);
    $isApi || $path === '/health'
        ? json_out(['error' => 'Internal server error'], 500)
        : render('error', ['title' => 'Error', 'message' => 'Something went wrong on our side.'], 500);
}