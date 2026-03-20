<?php

namespace CalmBackup\Backup\Dumpers;

use CalmBackup\Backup\Exceptions\UnsupportedDriverException;

class DumperFactory
{
    public static function make(array $dbConfig): DumperInterface
    {
        return match ($dbConfig['driver']) {
            'sqlite' => new SqliteDumper($dbConfig['path'] ?? $dbConfig['database']),
            'mysql' => new MysqlDumper($dbConfig),
            'pgsql' => new PostgresDumper($dbConfig),
            default => throw new UnsupportedDriverException($dbConfig['driver']),
        };
    }
}
