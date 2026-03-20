<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Dumpers\SqliteDumper;
use PHPUnit\Framework\TestCase;

class SqliteDumperTest extends TestCase
{
    private string $tmpDir;
    private string $dbPath;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-sqlite-' . uniqid();
        mkdir($this->tmpDir, 0755, true);

        $this->dbPath = $this->tmpDir . '/test.sqlite';
        $pdo = new \PDO("sqlite:{$this->dbPath}");
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO users (name) VALUES ('Alice'), ('Bob')");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*'));
        @rmdir($this->tmpDir);
    }

    public function test_filename_returns_database_sqlite(): void
    {
        $dumper = new SqliteDumper($this->dbPath);
        $this->assertEquals('database.sqlite', $dumper->filename());
    }

    public function test_dump_creates_backup_file(): void
    {
        $dumper = new SqliteDumper($this->dbPath);
        $outputPath = $this->tmpDir . '/dump.sqlite';
        $dumper->dump($outputPath);

        $this->assertFileExists($outputPath);
        $this->assertGreaterThan(0, filesize($outputPath));
    }

    public function test_verify_returns_true_for_valid_dump(): void
    {
        $dumper = new SqliteDumper($this->dbPath);
        $outputPath = $this->tmpDir . '/dump.sqlite';
        $dumper->dump($outputPath);

        $this->assertTrue($dumper->verify($outputPath));
    }

    public function test_restore_replaces_database(): void
    {
        $dumper = new SqliteDumper($this->dbPath);
        $dumpPath = $this->tmpDir . '/dump.sqlite';
        $dumper->dump($dumpPath);

        // Modify original
        $pdo = new \PDO("sqlite:{$this->dbPath}");
        $pdo->exec('DELETE FROM users');

        // Restore
        $dumper->restore($dumpPath);

        // Verify data is back
        $pdo = new \PDO("sqlite:{$this->dbPath}");
        $count = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $this->assertEquals(2, $count);
    }
}
