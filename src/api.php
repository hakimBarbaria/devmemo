<?php
// JSON API: /api/memos ... (this is what you curl and what ZAP scans)
function api(string $method, string $path): void
{
    if (!preg_match('#^/memos(?:/(\d+))?(/like)?$#', $path, $m)) {
        json_out(['error' => 'Not found'], 404);
    }
    $id = ($m[1] ?? '') !== '' ? (int)$m[1] : null;
    $isLike = !empty($m[2]);
    $body = json_decode(file_get_contents('php://input'), true);
    $body = is_array($body) ? $body : [];

    if ($id === null) {
        if ($method === 'GET') {
            json_out(memo_all($_GET['type'] ?? null));
        }
        if ($method === 'POST') {
            if ($errors = memo_validate($body)) {
                json_out(['errors' => $errors], 422);
            }
            json_out(memo_find(memo_create($body)), 201);
        }
        json_out(['error' => 'Method not allowed'], 405);
    }

    $memo = memo_find($id) or json_out(['error' => 'Memo not found'], 404);

    if ($isLike && $method === 'POST') {
        memo_like($id);
        json_out(memo_find($id));
    }
    if ($method === 'GET') {
        json_out($memo + ['comments' => comments_for($id)]);
    }
    if ($method === 'PUT') {
        if ($errors = memo_validate($body)) {
            json_out(['errors' => $errors], 422);
        }
        memo_update($id, $body);
        json_out(memo_find($id));
    }
    if ($method === 'DELETE') {
        memo_delete($id);
        json_out(null, 204);
    }
    json_out(['error' => 'Method not allowed'], 405);
}
