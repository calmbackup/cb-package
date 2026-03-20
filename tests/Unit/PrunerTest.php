<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Services\Pruner;
use PHPUnit\Framework\TestCase;

class PrunerTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-prune-' . uniqid();
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*'));
        @rmdir($this->tmpDir);
    }

    public function test_deletes_old_confirmed_backups(): void
    {
        $oldFile = $this->tmpDir . '/backup-old.tar.gz.enc';
        file_put_contents($oldFile, 'old');
        touch($oldFile, time() - (8 * 86400)); // 8 days old

        $pruner = new Pruner();
        $deleted = $pruner->prune($this->tmpDir, 7, ['backup-old.tar.gz.enc']);

        $this->assertEquals(1, $deleted);
        $this->assertFileDoesNotExist($oldFile);
    }

    public function test_keeps_recent_backups(): void
    {
        $recentFile = $this->tmpDir . '/backup-recent.tar.gz.enc';
        file_put_contents($recentFile, 'recent');
        touch($recentFile, time() - (3 * 86400)); // 3 days old

        $pruner = new Pruner();
        $deleted = $pruner->prune($this->tmpDir, 7, ['backup-recent.tar.gz.enc']);

        $this->assertEquals(0, $deleted);
        $this->assertFileExists($recentFile);
    }

    public function test_keeps_old_unconfirmed_backups(): void
    {
        $unconfirmed = $this->tmpDir . '/backup-nocloud.tar.gz.enc';
        file_put_contents($unconfirmed, 'no cloud copy');
        touch($unconfirmed, time() - (30 * 86400)); // 30 days old

        $pruner = new Pruner();
        $deleted = $pruner->prune($this->tmpDir, 7, []); // not in confirmed list

        $this->assertEquals(0, $deleted);
        $this->assertFileExists($unconfirmed);
    }

    public function test_ignores_non_enc_files(): void
    {
        $textFile = $this->tmpDir . '/notes.txt';
        file_put_contents($textFile, 'not a backup');
        touch($textFile, time() - (30 * 86400));

        $pruner = new Pruner();
        $deleted = $pruner->prune($this->tmpDir, 7, []);

        $this->assertEquals(0, $deleted);
        $this->assertFileExists($textFile);
    }
}
