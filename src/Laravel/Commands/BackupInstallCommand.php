<?php

namespace CalmBackup\Backup\Laravel\Commands;

use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Version;
use Illuminate\Console\Command;

class BackupInstallCommand extends Command
{
    protected $signature = 'backup:install';

    protected $description = 'Interactive setup wizard for CalmBackup';

    public function handle(): int
    {
        $this->info('CalmBackup Setup');
        $this->line(str_repeat('=', 40));

        $apiKey = $this->ask('API Key (from app.calmbackup.com)');

        if (empty($apiKey)) {
            $this->error('API key is required.');

            return self::FAILURE;
        }

        $this->output->write('  Verifying... ');

        try {
            $client = new ApiClient($apiKey, 'https://app.calmbackup.com/api/v1', Version::CURRENT);
            $client->getAccount();
            $this->info('✓ Connected');
        } catch (\Throwable $e) {
            $this->error('✗ ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->output->write('Generating encryption key... ');
        $encryptionKey = bin2hex(random_bytes(32));
        $this->info('✓');

        // Write to .env
        $envPath = base_path('.env');
        $envContent = file_get_contents($envPath);

        if (! str_contains($envContent, 'CALMBACKUP_API_KEY')) {
            file_put_contents($envPath, $envContent . "\nCALMBACKUP_API_KEY={$apiKey}\nCALMBACKUP_ENCRYPTION_KEY={$encryptionKey}\n");
            $this->line('Added CALMBACKUP_API_KEY and CALMBACKUP_ENCRYPTION_KEY to .env');
        }

        // Publish config
        $this->call('vendor:publish', ['--tag' => 'calmbackup-config']);

        // Recovery key
        $recoveryPath = base_path('calmbackup-recovery-key.txt');
        $content = "CALMBACKUP RECOVERY KEY\n=======================\nCreated: " . date('Y-m-d') . "\n\nEncryption Key: {$encryptionKey}\n\nSTORE THIS FILE SAFELY. Without this key, your backups\nCANNOT be recovered. CalmBackup does not have a copy of this key.\n";
        file_put_contents($recoveryPath, $content);
        $this->line("Recovery key saved to: {$recoveryPath}");

        // .gitignore
        $gitignorePath = base_path('.gitignore');
        $existing = file_exists($gitignorePath) ? file_get_contents($gitignorePath) : '';

        if (! str_contains($existing, 'calmbackup-recovery-key.txt')) {
            file_put_contents($gitignorePath, $existing . "\ncalmbackup-recovery-key.txt\n");
        }

        if ($this->confirm('Run your first backup now?', true)) {
            return $this->call('backup:run');
        }

        return self::SUCCESS;
    }
}
