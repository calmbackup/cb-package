<?php

namespace CalmBackup\Backup;

class StatusResult
{
    public function __construct(
        public readonly int $localCount,
        public readonly int $localSizeBytes,
        public readonly ?string $lastBackupAt,
        public readonly bool $keyValid,
        public readonly bool $apiConnected,
        public readonly int $cloudCount,
        public readonly int $cloudSizeBytes,
    ) {}
}
