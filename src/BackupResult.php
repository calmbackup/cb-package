<?php

namespace CalmBackup\Backup;

class BackupResult
{
    public function __construct(
        public readonly bool $success,
        public readonly string $filename = '',
        public readonly int $size = 0,
        public readonly float $duration = 0,
        public readonly ?string $error = null,
    ) {}
}
