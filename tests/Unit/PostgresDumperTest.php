<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Dumpers\PostgresDumper;
use PHPUnit\Framework\TestCase;

class PostgresDumperTest extends TestCase
{
    public function test_filename_returns_database_pgdump(): void
    {
        $dumper = new PostgresDumper([
            'host' => 'localhost',
            'port' => 5432,
            'database' => 'app',
            'username' => 'postgres',
            'password' => '',
        ]);

        $this->assertEquals('database.pgdump', $dumper->filename());
    }

    public function test_constructor_accepts_config_array(): void
    {
        $config = [
            'host' => '127.0.0.1',
            'port' => 5433,
            'database' => 'mydb',
            'username' => 'admin',
            'password' => 'secret',
        ];

        $dumper = new PostgresDumper($config);
        $this->assertInstanceOf(PostgresDumper::class, $dumper);
    }
}
