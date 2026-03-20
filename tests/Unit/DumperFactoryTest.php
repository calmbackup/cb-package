<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Dumpers\DumperFactory;
use CalmBackup\Backup\Dumpers\MysqlDumper;
use CalmBackup\Backup\Dumpers\PostgresDumper;
use CalmBackup\Backup\Dumpers\SqliteDumper;
use CalmBackup\Backup\Exceptions\UnsupportedDriverException;
use PHPUnit\Framework\TestCase;

class DumperFactoryTest extends TestCase
{
    public function test_creates_sqlite_dumper(): void
    {
        $dumper = DumperFactory::make(['driver' => 'sqlite', 'path' => '/tmp/db.sqlite']);
        $this->assertInstanceOf(SqliteDumper::class, $dumper);
    }

    public function test_creates_mysql_dumper(): void
    {
        $dumper = DumperFactory::make([
            'driver' => 'mysql', 'host' => 'localhost',
            'port' => 3306, 'database' => 'app',
            'username' => 'root', 'password' => '',
        ]);
        $this->assertInstanceOf(MysqlDumper::class, $dumper);
    }

    public function test_creates_postgres_dumper(): void
    {
        $dumper = DumperFactory::make([
            'driver' => 'pgsql', 'host' => 'localhost',
            'port' => 5432, 'database' => 'app',
            'username' => 'postgres', 'password' => '',
        ]);
        $this->assertInstanceOf(PostgresDumper::class, $dumper);
    }

    public function test_throws_for_unsupported_driver(): void
    {
        $this->expectException(UnsupportedDriverException::class);
        DumperFactory::make(['driver' => 'oracle']);
    }
}
