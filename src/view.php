<?php
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function partial(string $__file, array $__vars = []): void
{
    extract($__vars);
    require __DIR__ . '/../views/partials/' . $__file . '.phtml';
}

function render(string $__view, array $__data = [], int $__status = 200): void
{
    http_response_code($__status);
    extract($__data);
    ob_start();
    require __DIR__ . '/../views/' . $__view . '.phtml';
    $content = ob_get_clean();
    require __DIR__ . '/../views/layout.phtml';
    exit;
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    if ($status !== 204) {
        header('Content-Type: application/json');
        echo json_encode($data);
    }
    exit;
}
