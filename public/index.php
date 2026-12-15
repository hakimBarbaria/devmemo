<?php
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
        db(); // fails -> 500 if the database is unreachable
        json_out(['status' => 'ok']);
    }
    $isApi ? api($method, substr($path, 4)) : web($method, $path);
} catch (Throwable $t) {
    error_log(json_encode(['level' => 'error', 'path' => $path, 'message' => $t->getMessage()]));
    $isApi || $path === '/health'
        ? json_out(['error' => 'Internal server error'], 500)
        : render('error', ['title' => 'Error', 'message' => 'Something went wrong on our side.'], 500);
}
