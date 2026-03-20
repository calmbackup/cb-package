<?php

namespace CalmBackup\Backup\Tests\Feature;

use CalmBackup\Backup\Config;
use CalmBackup\Backup\Dumpers\DumperFactory;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Archiver;
use CalmBackup\Backup\Services\Encryptor;
use CalmBackup\Backup\Services\Uploader;
use Mockery;
use PHPUnit\Framework\TestCase;

class RestoreFlowTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-restore-' . uniqid();
        mkdir($this->tmpDir . '/backups', 0755, true);
        mkdir($this->tmpDir . '/extract', 0755, true);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->deleteDir($this->tmpDir);
    }

    public function test_full_backup_and_restore_cycle(): void
    {
        $encryptionKey = bin2hex(random_bytes(32));
        $dbPath = $this->tmpDir . '/original.sqlite';

        // 1. Create a real SQLite database with data
        $pdo = new \PDO("sqlite:{$dbPath}");
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
        $pdo->exec("INSERT INTO users (name, email) VALUES ('Alice', 'alice@example.com')");
        $pdo->exec("INSERT INTO users (name, email) VALUES ('Bob', 'bob@example.com')");
        $pdo->exec("INSERT INTO users (name, email) VALUES ('Charlie', 'charlie@example.com')");
        unset($pdo);

        // 2. Create a backup: dump → archive → encrypt (using real services)
        $dumper = DumperFactory::make(['driver' => 'sqlite', 'path' => $dbPath]);
        $dumpPath = $this->tmpDir . '/' . $dumper->filename();
        $dumper->dump($dumpPath);

        $archiver = new Archiver();
        $archivePath = $this->tmpDir . '/backup.tar.gz';
        $archiver->create($dumpPath, [], $archivePath);

        $encryptor = new Encryptor($encryptionKey);
        $encryptedPath = $this->tmpDir . '/backups/backup-2026-03-20-120000.tar.gz.enc';
        $encryptor->encrypt($archivePath, $encryptedPath);

        $this->assertFileExists($encryptedPath);

        // 3. Destroy the original database
        $pdo = new \PDO("sqlite:{$dbPath}");
        $pdo->exec('DROP TABLE users');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
        $count = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $this->assertEquals(0, $count, 'Database should be empty before restore');
        unset($pdo);

        // 4. Simulate the restore flow (mirroring RestoreCommand logic):
        //    decrypt → extract → restore

        // Decrypt
        $decryptedPath = $this->tmpDir . '/restored.tar.gz';
        $encryptor->decrypt($encryptedPath, $decryptedPath);
        $this->assertFileExists($decryptedPath);

        // Extract
        $extractDir = $this->tmpDir . '/extract';
        $archiver->extract($decryptedPath, $extractDir);
        $restoredDumpPath = $extractDir . '/' . $dumper->filename();
        $this->assertFileExists($restoredDumpPath);

        // Restore database
        $dumper->restore($restoredDumpPath);

        // 5. Verify the database was restored correctly
        $pdo = new \PDO("sqlite:{$dbPath}");
        $count = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $this->assertEquals(3, $count, 'All three users should be restored');

        $names = $pdo->query('SELECT name FROM users ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertEquals(['Alice', 'Bob', 'Charlie'], $names);

        $alice = $pdo->query("SELECT email FROM users WHERE name = 'Alice'")->fetchColumn();
        $this->assertEquals('alice@example.com', $alice);
    }

    public function test_restore_with_mocked_api_download(): void
    {
        $encryptionKey = bin2hex(random_bytes(32));
        $dbPath = $this->tmpDir . '/app.sqlite';

        // Create database
        $pdo = new \PDO("sqlite:{$dbPath}");
        $pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT)');
        $pdo->exec("INSERT INTO posts (title) VALUES ('First Post')");
        $pdo->exec("INSERT INTO posts (title) VALUES ('Second Post')");
        unset($pdo);

        // Build a real encrypted backup
        $dumper = DumperFactory::make(['driver' => 'sqlite', 'path' => $dbPath]);
        $dumpPath = $this->tmpDir . '/' . $dumper->filename();
        $dumper->dump($dumpPath);

        $archiver = new Archiver();
        $archivePath = $this->tmpDir . '/backup.tar.gz';
        $archiver->create($dumpPath, [], $archivePath);

        $encryptor = new Encryptor($encryptionKey);
        $encryptedFilename = 'backup-2026-03-20-140000.tar.gz.enc';
        $encryptedPath = $this->tmpDir . '/backups/' . $encryptedFilename;
        $encryptor->encrypt($archivePath, $encryptedPath);

        // Mock ApiClient to return backup metadata
        $apiClient = Mockery::mock(ApiClient::class);
        $apiClient->shouldReceive('getBackup')->with('bk_restore_test')->andReturn([
            'id' => 'bk_restore_test',
            'filename' => $encryptedFilename,
            'download_url' => 'https://r2.example.com/download/fake',
            'size' => filesize($encryptedPath),
            'created_at' => '2026-03-20T14:00:00Z',
        ]);

        // Mock Uploader to "download" by copying the local encrypted file
        $uploader = Mockery::mock(Uploader::class);
        $uploader->shouldReceive('download')
            ->withArgs(function (string $url, string $outputPath) use ($encryptedPath) {
                // Simulate download by copying the encrypted backup
                copy($encryptedPath, $outputPath);
                return true;
            });

        // Destroy the original database
        $pdo = new \PDO("sqlite:{$dbPath}");
        $pdo->exec('DELETE FROM posts');
        $this->assertEquals(0, $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn());
        unset($pdo);

        // Execute the restore flow using mocked services
        $backup = $apiClient->getBackup('bk_restore_test');

        $restoreTmpDir = $this->tmpDir . '/restore-tmp';
        mkdir($restoreTmpDir, 0755, true);
        $downloadedPath = $restoreTmpDir . '/' . $backup['filename'];

        $uploader->download($backup['download_url'], $downloadedPath);
        $this->assertFileExists($downloadedPath);

        $decryptedArchive = $restoreTmpDir . '/backup.tar.gz';
        $encryptor->decrypt($downloadedPath, $decryptedArchive);

        $extractDir = $restoreTmpDir . '/extracted';
        mkdir($extractDir, 0755, true);
        $archiver->extract($decryptedArchive, $extractDir);

        $restoredDump = $extractDir . '/' . $dumper->filename();
        $dumper->restore($restoredDump);

        // Verify restore
        $pdo = new \PDO("sqlite:{$dbPath}");
        $count = $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
        $this->assertEquals(2, $count);

        $titles = $pdo->query('SELECT title FROM posts ORDER BY title')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertEquals(['First Post', 'Second Post'], $titles);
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
