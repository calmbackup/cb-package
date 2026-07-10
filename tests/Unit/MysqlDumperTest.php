<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Dumpers\MysqlDumper;
use PHPUnit\Framework\TestCase;

class MysqlDumperTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-mysql-' . uniqid();
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*'));
        @rmdir($this->tmpDir);
    }

    public function test_filename_returns_database_sql(): void
    {
        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->assertEquals('database.sql', $dumper->filename());
    }

    public function test_constructor_accepts_config_array(): void
    {
        $config = [
            'host' => '127.0.0.1',
            'port' => 3307,
            'database' => 'mydb',
            'username' => 'admin',
            'password' => 'secret',
        ];

        $dumper = new MysqlDumper($config);
        $this->assertInstanceOf(MysqlDumper::class, $dumper);
    }

    public function test_verify_returns_true_when_dump_contains_marker(): void
    {
        $dumpPath = $this->tmpDir . '/database.sql';
        file_put_contents($dumpPath, "-- MySQL dump\nCREATE TABLE t;\n-- Dump completed on 2026-03-20\n");

        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->assertTrue($dumper->verify($dumpPath));
    }

    public function test_verify_throws_when_dump_missing_marker(): void
    {
        $dumpPath = $this->tmpDir . '/database.sql';
        file_put_contents($dumpPath, "-- MySQL dump\nCREATE TABLE t;\n");

        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no "-- Dump completed" marker');
        $dumper->verify($dumpPath);
    }

    public function test_verify_throws_when_dump_is_empty(): void
    {
        $dumpPath = $this->tmpDir . '/database.sql';
        file_put_contents($dumpPath, '');

        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('dump file is empty or missing');
        $dumper->verify($dumpPath);
    }

    public function test_verify_returns_true_when_marker_present_in_large_dump(): void
    {
        $dumpPath = $this->tmpDir . '/database.sql';
        $handle = fopen($dumpPath, 'wb');
        fwrite($handle, "-- MySQL dump\n");

        // Write well beyond the 4096-byte tail window verify() reads.
        for ($i = 0; $i < 100_000; $i++) {
            fwrite($handle, "INSERT INTO t VALUES ({$i});\n");
        }

        fwrite($handle, "-- Dump completed on 2026-03-20\n");
        fclose($handle);

        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->assertTrue($dumper->verify($dumpPath));
    }

    public function test_verify_throws_when_large_dump_is_truncated(): void
    {
        $dumpPath = $this->tmpDir . '/database.sql';
        $handle = fopen($dumpPath, 'wb');
        fwrite($handle, "-- MySQL dump\n");

        for ($i = 0; $i < 100_000; $i++) {
            fwrite($handle, "INSERT INTO t VALUES ({$i});\n");
        }

        fclose($handle);

        $dumper = new MysqlDumper([
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'app',
            'username' => 'root',
            'password' => '',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('likely truncated');
        $dumper->verify($dumpPath);
    }
}
