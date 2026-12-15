<?php
// HTML pages rendered with .phtml views.
function web(string $method, string $path): void
{
    $empty = ['title' => '', 'content' => '', 'type' => 'tip', 'author' => ''];

    if ($path === '/' && $method === 'GET') {
        $type = $_GET['type'] ?? null;
        render('list', ['title' => 'All memos', 'memos' => memo_all($type), 'active' => $type]);
    }
    if ($path === '/memos/new' && $method === 'GET') {
        render('form', ['title' => 'New memo', 'memo' => $empty, 'errors' => [], 'action' => '/memos']);
    }
    if ($path === '/memos' && $method === 'POST') {
        if ($errors = memo_validate($_POST)) {
            render('form', ['title' => 'New memo', 'memo' => $_POST + $empty, 'errors' => $errors, 'action' => '/memos'], 422);
        }
        redirect('/memos/' . memo_create($_POST));
    }

    if (!preg_match('#^/memos/(\d+)(?:/(edit|delete|like|comments))?$#', $path, $m)) {
        render('error', ['title' => 'Not found', 'message' => 'This page does not exist.'], 404);
    }
    $id = (int)$m[1];
    $action = $m[2] ?? '';
    $memo = memo_find($id) ?? render('error', ['title' => 'Not found', 'message' => 'This memo does not exist.'], 404);

    if ($method === 'GET' && $action === '') {
        render('show', ['title' => $memo['title'], 'memo' => $memo, 'comments' => comments_for($id), 'errors' => []]);
    }
    if ($method === 'GET' && $action === 'edit') {
        render('form', ['title' => 'Edit memo', 'memo' => $memo, 'errors' => [], 'action' => "/memos/$id"]);
    }
    if ($method === 'POST' && $action === '') {
        if ($errors = memo_validate($_POST)) {
            render('form', ['title' => 'Edit memo', 'memo' => $_POST + $memo, 'errors' => $errors, 'action' => "/memos/$id"], 422);
        }
        memo_update($id, $_POST);
        redirect("/memos/$id");
    }
    if ($method === 'POST' && $action === 'delete') {
        memo_delete($id);
        redirect('/');
    }
    if ($method === 'POST' && $action === 'like') {
        memo_like($id);
        redirect("/memos/$id");
    }
    if ($method === 'POST' && $action === 'comments') {
        $author = trim($_POST['author'] ?? '');
        $text = trim($_POST['body'] ?? '');
        if ($author === '' || $text === '') {
            $errors = ['author' => $author === '' ? 'Required.' : null, 'body' => $text === '' ? 'Required.' : null];
            render('show', ['title' => $memo['title'], 'memo' => $memo, 'comments' => comments_for($id), 'errors' => array_filter($errors)], 422);
        }
        comment_add($id, $author, $text);
        redirect("/memos/$id");
    }
    render('error', ['title' => 'Not allowed', 'message' => 'This action is not allowed.'], 405);
}
