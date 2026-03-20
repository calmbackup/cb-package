<?php

namespace CalmBackup\Backup\Laravel\Commands;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Illuminate\Console\Command;

class BackupListCommand extends Command
{
    protected $signature = 'backup:list';

    protected $description = 'List local and cloud backups';

    public function handle(): int
    {
        $config = Config::fromLaravel();
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $calmBackup = new CalmBackup($config, $apiClient, new Uploader());

        $result = $calmBackup->list();

        $this->info("Local Backups ({$config->localPath}):");

        if (empty($result['local'])) {
            $this->line('  (none)');
        } else {
            foreach ($result['local'] as $backup) {
                $size = number_format($backup['size'] / 1024 / 1024, 1);
                $this->line('  ' . $backup['filename'] . "   {$size} MB   " . date('M j, H:i', strtotime($backup['created_at'])));
            }
        }

        $this->newLine();
        $this->info('Cloud Backups:');

        if (empty($result['cloud'])) {
            $this->line('  (none)');
        } else {
            foreach ($result['cloud'] as $b) {
                $size = number_format($b['size'] / 1024 / 1024, 1);
                $this->line("  {$b['id']}   {$b['filename']}   {$size} MB   " . date('M j, H:i', strtotime($b['created_at'])));
            }
        }

        return self::SUCCESS;
    }
}
