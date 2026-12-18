<?php

const OBS_SKIP = ['/health', '/metrics'];
const OBS_BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5];
const OBS_ROUTES = ['/', '/memos', '/memos/new', '/memos/{id}', '/memos/{id}/edit', '/memos/{id}/delete',
    '/memos/{id}/like', '/memos/{id}/comments', '/api/memos', '/api/memos/{id}', '/api/memos/{id}/like'];

function obs_ctx(?array $set = null): array
{
    static $ctx = [];
    if ($set !== null) {
        $ctx = $set;
    }
    return $ctx;
}

function log_json(string $level, string $message, array $extra = []): void
{
    $line = json_encode(['ts' => gmdate('c'), 'level' => $level, 'msg' => $message] + obs_ctx() + $extra, JSON_UNESCAPED_SLASHES);
    file_put_contents('php://stderr', $line . "\n");
}

function obs_route(string $path): string
{
    $route = preg_replace('#/\d+#', '/{id}', $path);
    return in_array($route, OBS_ROUTES, true) ? $route : 'other';
}

function obs_start(): void
{
    $start = microtime(true);
    $path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
    $trace = preg_match('/^00-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$/', $_SERVER['HTTP_TRACEPARENT'] ?? '', $m)
        ? $m[1] : bin2hex(random_bytes(16));
    $span = bin2hex(random_bytes(8));
    obs_ctx(['trace_id' => $trace, 'span_id' => $span]);
    header("traceparent: 00-$trace-$span-01");
    header("X-Trace-Id: $trace");

    register_shutdown_function(function () use ($start, $path) {
        try {
            if (in_array($path, OBS_SKIP, true)) {
                return;
            }
            $status = http_response_code() ?: 200;
            $seconds = microtime(true) - $start;
            $method = in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST', 'PUT', 'DELETE'], true)
                ? $_SERVER['REQUEST_METHOD'] : 'OTHER';
            log_json($status >= 500 ? 'error' : 'info', 'request', [
                'method' => $method, 'path' => $path, 'status' => $status,
                'duration_ms' => round($seconds * 1000, 2),
            ]);
            obs_record($method, obs_route($path), $status, $seconds);
        } catch (Throwable $t) {
            log_json('error', 'observability error', ['error' => $t->getMessage()]);
        }
    });
}

function obs_table(): void
{
    static $ready = false;
    if (!$ready) {
        db()->exec('CREATE TABLE IF NOT EXISTS metrics (
            name TEXT NOT NULL, labels TEXT NOT NULL, value REAL NOT NULL DEFAULT 0,
            PRIMARY KEY (name, labels))');
        $ready = true;
    }
}

function obs_add(string $name, string $labels, float $value): void
{
    $st = db()->prepare('INSERT INTO metrics (name, labels, value) VALUES (?, ?, ?)
        ON CONFLICT(name, labels) DO UPDATE SET value = value + excluded.value');
    $st->execute([$name, $labels, $value]);
}

function obs_record(string $method, string $route, int $status, float $seconds): void
{
    obs_table();
    db()->beginTransaction();
    obs_add('http_requests_total', sprintf('method="%s",path="%s",status="%d"', $method, $route, $status), 1);
    $path = 'path="' . $route . '"';
    foreach (OBS_BUCKETS as $le) {
        if ($seconds <= $le) {
            obs_add('http_request_duration_seconds_bucket', "$path,le=\"$le\"", 1);
        }
    }
    obs_add('http_request_duration_seconds_bucket', "$path,le=\"+Inf\"", 1);
    obs_add('http_request_duration_seconds_sum', $path, $seconds);
    obs_add('http_request_duration_seconds_count', $path, 1);
    db()->commit();
}

function metrics_out(): void
{
    obs_table();
    $by = [];
    foreach (db()->query('SELECT name, labels, value FROM metrics ORDER BY name, labels')->fetchAll() as $r) {
        $by[$r['name']][] = sprintf('%s{%s} %.6f', $r['name'], $r['labels'], $r['value']);
    }
    $out = "# HELP http_requests_total Total HTTP requests.\n# TYPE http_requests_total counter\n";
    $out .= implode("\n", $by['http_requests_total'] ?? []) . "\n";
    $out .= "# HELP http_request_duration_seconds Request duration in seconds.\n# TYPE http_request_duration_seconds histogram\n";
    foreach (['_bucket', '_sum', '_count'] as $suffix) {
        $out .= implode("\n", $by['http_request_duration_seconds' . $suffix] ?? []) . "\n";
    }
    $memos = (int)db()->query('SELECT COUNT(*) FROM memos')->fetchColumn();
    $out .= "# HELP devmemo_memos Memos currently stored.\n# TYPE devmemo_memos gauge\ndevmemo_memos $memos\n";
    header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
    echo $out;
    exit;
}