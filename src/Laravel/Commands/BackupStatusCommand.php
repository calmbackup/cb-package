<?php

namespace CalmBackup\Backup\Laravel\Commands;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Illuminate\Console\Command;

class BackupStatusCommand extends Command
{
    protected $signature = 'backup:status';

    protected $description = 'CalmBackup health check';

    public function handle(): int
    {
        $config = Config::fromLaravel();
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $calmBackup = new CalmBackup($config, $apiClient, new Uploader());

        $status = $calmBackup->status();

        $this->info('CalmBackup Status');
        $this->line(str_repeat('=', 40));

        $localSizeMb = number_format($status->localSizeBytes / 1024 / 1024, 0);
        $this->line("Local backups:   {$status->localCount} ({$localSizeMb} MB)");

        if ($status->lastBackupAt) {
            $this->line('Last backup:     ' . date('M j, H:i', strtotime($status->lastBackupAt)));
        }

        if ($status->localCount > 0) {
            $this->line('Encryption key:  ' . ($status->keyValid ? '✓ Valid' : '✗ Key mismatch!'));
        }

        if ($status->apiConnected) {
            $this->line('API connection:  ✓ Connected');
            $this->line("Cloud backups:   {$status->cloudCount}");
        } else {
            $this->error('API connection:  ✗ Could not connect');
        }

        return self::SUCCESS;
    }
}
