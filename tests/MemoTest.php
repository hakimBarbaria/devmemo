<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/memos.php';

final class MemoTest extends TestCase
{
    private static string $dbFile;

    public static function setUpBeforeClass(): void
    {
        self::$dbFile = sys_get_temp_dir() . '/devmemo_test_' . uniqid() . '.sqlite';
        putenv('DB_PATH=' . self::$dbFile);
    }

    public static function tearDownAfterClass(): void
    {
        @unlink(self::$dbFile);
    }

    protected function setUp(): void
    {
        db()->exec('DELETE FROM comments');
        db()->exec('DELETE FROM memos');
    }

    private function validMemo(array $override = []): array
    {
        return $override + [
            'title'   => 'Fix CORS',
            'content' => 'Add the Access-Control-Allow-Origin header.',
            'type'    => 'bug-fix',
            'author'  => 'hakim',
        ];
    }

    public function testValidMemoHasNoErrors(): void
    {
        $this->assertSame([], memo_validate($this->validMemo()));
    }

    public static function invalidMemos(): array
    {
        return [
            'empty title'       => [['title' => ''], 'title'],
            'blank author'      => [['author' => '   '], 'author'],
            'missing content'   => [['content' => ''], 'content'],
            'unknown type'      => [['type' => 'poem'], 'type'],
            'title too long'    => [['title' => str_repeat('a', 121)], 'title'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidMemos')]
    public function testInvalidMemoReportsTheRightField(array $override, string $field): void
    {
        $errors = memo_validate($this->validMemo($override));
        $this->assertArrayHasKey($field, $errors);
    }

    public function testCreatedMemoCanBeReadBack(): void
    {
        $id = memo_create($this->validMemo());
        $memo = memo_find($id);

        $this->assertNotNull($memo);
        $this->assertSame('Fix CORS', $memo['title']);
        $this->assertSame(0, (int)$memo['likes']);
    }

    public function testLikeIncrementsByExactlyOne(): void
    {
        $id = memo_create($this->validMemo());
        memo_like($id);
        memo_like($id);

        $this->assertSame(2, (int)memo_find($id)['likes']);
    }

    public function testDeletingAMemoDeletesItsComments(): void
    {
        $id = memo_create($this->validMemo());
        comment_add($id, 'sara', 'Thanks, this saved me.');
        $this->assertCount(1, comments_for($id));

        memo_delete($id);

        $this->assertNull(memo_find($id));
        $this->assertCount(0, comments_for($id));
    }

    public function testFilteringByTypeOnlyReturnsThatType(): void
    {
        memo_create($this->validMemo(['type' => 'tip']));
        memo_create($this->validMemo(['type' => 'idea']));

        $tips = memo_all('tip');

        $this->assertCount(1, $tips);
        $this->assertSame('tip', $tips[0]['type']);
    }
}
