<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/observability.php';

final class ObservabilityTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        putenv('DB_PATH=' . sys_get_temp_dir() . '/devmemo_obs_' . uniqid() . '.sqlite');
    }

    protected function setUp(): void
    {
        obs_table();
        db()->exec('DELETE FROM metrics');
    }

    public function testIdsAreCollapsedIntoOneRoute(): void
    {
        $this->assertSame('/memos/{id}', obs_route('/memos/42'));
        $this->assertSame('/api/memos/{id}/like', obs_route('/api/memos/7/like'));
    }

    public function testUnknownPathsBecomeOther(): void
    {
        $this->assertSame('other', obs_route('/wp-admin'));
        $this->assertSame('other', obs_route('/x"injected'));
    }

    public function testRecordingTwiceIncrementsTheCounter(): void
    {
        obs_record('GET', '/', 200, 0.01);
        obs_record('GET', '/', 200, 0.02);
        $value = db()->query(
            "SELECT value FROM metrics WHERE name = 'http_requests_total' AND labels = 'method=\"GET\",path=\"/\",status=\"200\"'"
        )->fetchColumn();
        $this->assertSame(2.0, (float)$value);
    }
}
