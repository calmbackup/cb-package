<?php

namespace CalmBackup\Backup\Laravel\Commands;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Illuminate\Console\Command;

class BackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore {backup-id?}';

    protected $description = 'Restore from a backup';

    public function handle(): int
    {
        $config = Config::fromLaravel();
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $uploader = new Uploader();
        $calmBackup = new CalmBackup($config, $apiClient, $uploader);

        $backupId = $this->argument('backup-id');

        if (! $backupId) {
            $result = $apiClient->listBackups(1, 10);

            if (empty($result['data'])) {
                $this->error('No backups found.');

                return self::FAILURE;
            }

            $choices = [];

            foreach ($result['data'] as $b) {
                $size = number_format($b['size'] / 1024 / 1024, 1);
                $choices[$b['id']] = "{$b['filename']} ({$size} MB)";
            }

            $backupId = $this->choice('Select a backup to restore:', $choices);
        }

        if (! $this->confirm('⚠  This will REPLACE the current database. Continue?', false)) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        $calmBackup->restore($backupId, fn (string $msg) => $this->line($msg));

        $this->output->write('Clearing caches... ');
        $this->callSilently('cache:clear');
        $this->callSilently('config:clear');
        $this->info('✓');

        $this->newLine();
        $this->info('✓ Restore complete.');

        return self::SUCCESS;
    }
}
