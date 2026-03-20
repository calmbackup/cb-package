<?php

namespace CalmBackup\Backup\Exceptions;

class UnsupportedDriverException extends \RuntimeException
{
    public function __construct(string $driver)
    {
        parent::__construct("Unsupported database driver: {$driver}. Supported: sqlite, mysql, pgsql");
    }
}
