<?php

namespace CalmBackup\Backup\Laravel\Commands;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Illuminate\Console\Command;

class BackupRunCommand extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Create an encrypted backup and upload to CalmBackup';

    public function handle(): int
    {
        try {
            $config = Config::fromLaravel();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $uploader = new Uploader();
        $backup = new CalmBackup($config, $apiClient, $uploader);

        $result = $backup->backup(fn ($msg) => $this->line($msg));

        if ($result->success) {
            $sizeMb = number_format($result->size / 1024 / 1024, 1);
            $this->info("✓ Backup complete: {$result->filename} ({$sizeMb} MB)");

            return self::SUCCESS;
        }

        $this->error("✗ Backup failed: {$result->error}");

        return self::FAILURE;
    }
}
