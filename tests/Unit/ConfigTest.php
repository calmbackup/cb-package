<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-test-' . uniqid();
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDir($this->tmpDir);
    }

    public function test_loads_config_from_file(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'api_key' => 'ak_live_test123',
            'encryption_key' => str_repeat('ab', 32),
            'api_url' => 'https://api.example.com',
            'database' => ['driver' => 'sqlite', 'path' => '/tmp/db.sqlite'],
            'directories' => [],
            'local_path' => 'backups',
            'local_retention_days' => 7,
        ], true) . ';');

        $config = Config::fromFile($configPath);

        $this->assertEquals('ak_live_test123', $config->apiKey);
        $this->assertEquals(str_repeat('ab', 32), $config->encryptionKey);
        $this->assertEquals('sqlite', $config->database['driver']);
    }

    public function test_throws_if_config_file_missing(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Config file not found');

        Config::fromFile($this->tmpDir . '/nonexistent.php');
    }

    public function test_throws_if_api_key_missing(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'encryption_key' => str_repeat('ab', 32),
            'database' => ['driver' => 'sqlite', 'path' => '/tmp/db.sqlite'],
        ], true) . ';');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('api_key');

        Config::fromFile($configPath);
    }

    public function test_throws_if_encryption_key_missing(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'api_key' => 'ak_live_test',
            'database' => ['driver' => 'sqlite', 'path' => '/tmp/db.sqlite'],
        ], true) . ';');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('encryption_key');

        Config::fromFile($configPath);
    }

    public function test_throws_if_database_missing(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'api_key' => 'ak_live_test',
            'encryption_key' => str_repeat('ab', 32),
        ], true) . ';');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('database');

        Config::fromFile($configPath);
    }

    public function test_defaults_api_url(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'api_key' => 'ak_live_test',
            'encryption_key' => str_repeat('ab', 32),
            'database' => ['driver' => 'sqlite', 'path' => '/tmp/db.sqlite'],
        ], true) . ';');

        $config = Config::fromFile($configPath);

        $this->assertEquals('https://app.calmbackup.com/api/v1', $config->apiUrl);
    }

    public function test_defaults_local_path_and_retention(): void
    {
        $configPath = $this->tmpDir . '/calmbackup.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'api_key' => 'ak_live_test',
            'encryption_key' => str_repeat('ab', 32),
            'database' => ['driver' => 'sqlite', 'path' => '/tmp/db.sqlite'],
        ], true) . ';');

        $config = Config::fromFile($configPath);

        $this->assertEquals('backups', $config->localPath);
        $this->assertEquals(7, $config->localRetentionDays);
    }

    public function test_from_array(): void
    {
        $config = Config::fromArray([
            'api_key' => 'ak_live_test',
            'encryption_key' => str_repeat('ab', 32),
            'api_url' => 'https://test.com/api/v1',
            'database' => ['driver' => 'mysql', 'host' => 'localhost', 'port' => 3306, 'database' => 'app', 'username' => 'root', 'password' => ''],
            'directories' => ['/uploads'],
            'local_path' => '/var/backups',
            'local_retention_days' => 14,
        ]);

        $this->assertEquals('ak_live_test', $config->apiKey);
        $this->assertEquals('mysql', $config->database['driver']);
        $this->assertEquals(['/uploads'], $config->directories);
        $this->assertEquals(14, $config->localRetentionDays);
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->deleteDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
