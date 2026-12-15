<?php
const MEMO_TYPES = ['bug-fix', 'tip', 'idea', 'snippet'];

function memo_all(?string $type = null): array
{
    $sql = 'SELECT m.*, (SELECT COUNT(*) FROM comments c WHERE c.memo_id = m.id) AS comments_count FROM memos m';
    $args = [];
    if ($type && in_array($type, MEMO_TYPES, true)) {
        $sql .= ' WHERE m.type = ?';
        $args[] = $type;
    }
    $st = db()->prepare($sql . ' ORDER BY m.id DESC');
    $st->execute($args);
    return $st->fetchAll();
}

function memo_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM memos WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Returns [field => message]; empty array means valid.
function memo_validate(array $d): array
{
    $errors = [];
    foreach (['title' => 120, 'content' => 5000, 'author' => 60] as $field => $max) {
        $v = trim((string)($d[$field] ?? ''));
        if ($v === '') {
            $errors[$field] = 'Required.';
        } elseif (mb_strlen($v) > $max) {
            $errors[$field] = "Max $max characters.";
        }
    }
    if (!in_array($d['type'] ?? '', MEMO_TYPES, true)) {
        $errors['type'] = 'Choose one of: ' . implode(', ', MEMO_TYPES) . '.';
    }
    return $errors;
}

function memo_values(array $d): array
{
    return [trim($d['title']), trim($d['content']), $d['type'], trim($d['author'])];
}

function memo_create(array $d): int
{
    $st = db()->prepare('INSERT INTO memos (title, content, type, author) VALUES (?, ?, ?, ?)');
    $st->execute(memo_values($d));
    return (int)db()->lastInsertId();
}

function memo_update(int $id, array $d): void
{
    $st = db()->prepare('UPDATE memos SET title = ?, content = ?, type = ?, author = ? WHERE id = ?');
    $st->execute([...memo_values($d), $id]);
}

function memo_delete(int $id): void
{
    db()->prepare('DELETE FROM memos WHERE id = ?')->execute([$id]);
}

function memo_like(int $id): void
{
    db()->prepare('UPDATE memos SET likes = likes + 1 WHERE id = ?')->execute([$id]);
}

function comments_for(int $memoId): array
{
    $st = db()->prepare('SELECT * FROM comments WHERE memo_id = ? ORDER BY id ASC');
    $st->execute([$memoId]);
    return $st->fetchAll();
}

function comment_add(int $memoId, string $author, string $body): void
{
    $st = db()->prepare('INSERT INTO comments (memo_id, author, body) VALUES (?, ?, ?)');
    $st->execute([$memoId, trim($author), trim($body)]);
}
