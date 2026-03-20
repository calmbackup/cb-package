<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Dumpers\DumperInterface;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Archiver;
use CalmBackup\Backup\Services\Encryptor;
use CalmBackup\Backup\Services\Pruner;
use CalmBackup\Backup\Services\Uploader;
use Mockery;
use PHPUnit\Framework\TestCase;

class CalmBackupTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-orch-' . uniqid();
        mkdir($this->tmpDir . '/backups', 0755, true);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->deleteDir($this->tmpDir);
    }

    public function test_backup_pipeline_runs_all_steps(): void
    {
        $config = Config::fromArray([
            'api_key' => 'ak_live_test',
            'encryption_key' => bin2hex(random_bytes(32)),
            'database' => ['driver' => 'sqlite', 'path' => $this->tmpDir . '/test.sqlite'],
            'directories' => [],
            'local_path' => $this->tmpDir . '/backups',
            'local_retention_days' => 7,
        ]);

        // Create a real SQLite database
        $pdo = new \PDO("sqlite:{$this->tmpDir}/test.sqlite");
        $pdo->exec('CREATE TABLE t (id INTEGER)');
        $pdo->exec('INSERT INTO t VALUES (1)');
        unset($pdo);

        $apiClient = Mockery::mock(ApiClient::class);
        $apiClient->shouldReceive('requestUploadUrl')->andReturn([
            'backup_id' => 'bk_test123',
            'upload_url' => 'https://r2.example.com/upload',
            'expires_in' => 900,
        ]);
        $apiClient->shouldReceive('confirmBackup')->andReturn([
            'id' => 'bk_test123',
            'status' => 'confirmed',
        ]);
        $apiClient->shouldReceive('listBackups')->andReturn([
            'data' => [],
            'meta' => ['total' => 0],
        ]);

        $uploader = Mockery::mock(Uploader::class);
        $uploader->shouldReceive('upload');

        $backup = new CalmBackup(
            config: $config,
            apiClient: $apiClient,
            uploader: $uploader,
        );

        $messages = [];
        $result = $backup->backup(function (string $msg) use (&$messages) {
            $messages[] = $msg;
        });

        $this->assertTrue($result->success);
        $this->assertNotEmpty($result->filename);
        $this->assertGreaterThan(0, $result->size);
        $this->assertGreaterThan(0, $result->duration);

        // Verify local backup file exists
        $localFiles = glob($this->tmpDir . '/backups/*.tar.gz.enc');
        $this->assertCount(1, $localFiles);
    }

    public function test_backup_preserves_local_copy_when_upload_fails(): void
    {
        $config = Config::fromArray([
            'api_key' => 'ak_live_test',
            'encryption_key' => bin2hex(random_bytes(32)),
            'database' => ['driver' => 'sqlite', 'path' => $this->tmpDir . '/test.sqlite'],
            'directories' => [],
            'local_path' => $this->tmpDir . '/backups',
            'local_retention_days' => 7,
        ]);

        $pdo = new \PDO("sqlite:{$this->tmpDir}/test.sqlite");
        $pdo->exec('CREATE TABLE t (id INTEGER)');
        unset($pdo);

        $apiClient = Mockery::mock(ApiClient::class);
        $apiClient->shouldReceive('requestUploadUrl')->andThrow(
            new \CalmBackup\Backup\Exceptions\ConnectionException('Network error')
        );
        $apiClient->shouldReceive('listBackups')->andReturn([
            'data' => [],
            'meta' => ['total' => 0],
        ]);

        $uploader = Mockery::mock(Uploader::class);

        $backup = new CalmBackup(
            config: $config,
            apiClient: $apiClient,
            uploader: $uploader,
        );

        $result = $backup->backup(fn () => null);

        // Local backup should still exist
        $localFiles = glob($this->tmpDir . '/backups/*.tar.gz.enc');
        $this->assertCount(1, $localFiles);

        // But result indicates upload failure
        $this->assertFalse($result->success);
        $this->assertStringContainsString('Network error', $result->error);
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
