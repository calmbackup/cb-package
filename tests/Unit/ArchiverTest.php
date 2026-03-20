<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Services\Archiver;
use PHPUnit\Framework\TestCase;

class ArchiverTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-arch-' . uniqid();
        mkdir($this->tmpDir . '/source', 0755, true);
        mkdir($this->tmpDir . '/extract', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDir($this->tmpDir);
    }

    public function test_creates_archive_with_database_dump(): void
    {
        $dumpFile = $this->tmpDir . '/source/database.sql';
        file_put_contents($dumpFile, 'CREATE TABLE test;');

        $archiver = new Archiver();
        $archive = $archiver->create(
            dumpPath: $dumpFile,
            directories: [],
            outputPath: $this->tmpDir . '/backup.tar.gz',
        );

        $this->assertFileExists($archive);
        $this->assertStringEndsWith('.tar.gz', $archive);
    }

    public function test_creates_archive_with_directories(): void
    {
        $dumpFile = $this->tmpDir . '/source/database.sql';
        file_put_contents($dumpFile, 'CREATE TABLE test;');

        $uploadsDir = $this->tmpDir . '/source/uploads';
        mkdir($uploadsDir, 0755, true);
        file_put_contents($uploadsDir . '/photo.jpg', 'fake image data');

        $archiver = new Archiver();
        $archive = $archiver->create(
            dumpPath: $dumpFile,
            directories: [$uploadsDir],
            outputPath: $this->tmpDir . '/backup.tar.gz',
        );

        $this->assertFileExists($archive);
    }

    public function test_extract_recovers_files(): void
    {
        $dumpFile = $this->tmpDir . '/source/database.sql';
        file_put_contents($dumpFile, 'CREATE TABLE test;');

        $archiver = new Archiver();
        $archive = $archiver->create(
            dumpPath: $dumpFile,
            directories: [],
            outputPath: $this->tmpDir . '/backup.tar.gz',
        );

        $files = $archiver->extract($archive, $this->tmpDir . '/extract');

        $this->assertFileExists($this->tmpDir . '/extract/database.sql');
        $this->assertEquals('CREATE TABLE test;', file_get_contents($this->tmpDir . '/extract/database.sql'));
    }

    public function test_extract_recovers_directories(): void
    {
        $dumpFile = $this->tmpDir . '/source/database.sql';
        file_put_contents($dumpFile, 'db dump');

        $uploadsDir = $this->tmpDir . '/source/uploads';
        mkdir($uploadsDir . '/nested', 0755, true);
        file_put_contents($uploadsDir . '/file.txt', 'hello');
        file_put_contents($uploadsDir . '/nested/deep.txt', 'deep file');

        $archiver = new Archiver();
        $archive = $archiver->create(
            dumpPath: $dumpFile,
            directories: [$uploadsDir],
            outputPath: $this->tmpDir . '/backup.tar.gz',
        );

        $archiver->extract($archive, $this->tmpDir . '/extract');

        $this->assertFileExists($this->tmpDir . '/extract/database.sql');
        $this->assertFileExists($this->tmpDir . '/extract/uploads/file.txt');
        $this->assertFileExists($this->tmpDir . '/extract/uploads/nested/deep.txt');
        $this->assertEquals('deep file', file_get_contents($this->tmpDir . '/extract/uploads/nested/deep.txt'));
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) return;
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
