<?php

namespace CalmBackup\Backup\Cli;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;

class InitCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('init')
            ->setDescription('Interactive setup wizard')
            ->addOption('api-url', null, InputOption::VALUE_REQUIRED, 'Custom API base URL', 'https://app.calmbackup.com/api/v1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $helper = $this->getHelper('question');

        $output->writeln('<info>CalmBackup Setup</info>');
        $output->writeln(str_repeat('=', 40));
        $output->writeln('');

        // 1. API Key
        $apiKeyQ = new Question('API Key (from app.calmbackup.com): ');
        $apiKey = $helper->ask($input, $output, $apiKeyQ);

        if (empty($apiKey)) {
            $output->writeln('<error>API key is required.</error>');

            return Command::FAILURE;
        }

        // 2. Validate API key
        $apiUrl = $input->getOption('api-url');
        $output->write('  Verifying... ');

        try {
            $client = new ApiClient($apiKey, $apiUrl, Version::CURRENT);
            $client->getAccount();
            $output->writeln('<info>✓ Connected</info>');
        } catch (\Throwable $e) {
            $output->writeln('<error>✗ ' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        // 3. Generate encryption key
        $output->write('Generating encryption key... ');
        $encryptionKey = bin2hex(random_bytes(32));
        $output->writeln('<info>✓</info>');

        // 4. Database config
        $driverQ = new ChoiceQuestion('Database driver:', ['sqlite', 'mysql', 'pgsql'], 0);
        $driver = $helper->ask($input, $output, $driverQ);

        $dbConfig = ['driver' => $driver];

        if ($driver === 'sqlite') {
            $pathQ = new Question('Database path: ');
            $dbConfig['path'] = $helper->ask($input, $output, $pathQ);
        } else {
            $dbConfig['host'] = $helper->ask($input, $output, new Question('Database host [127.0.0.1]: ', '127.0.0.1'));
            $dbConfig['port'] = (int) $helper->ask($input, $output, new Question('Database port [' . ($driver === 'mysql' ? '3306' : '5432') . ']: ', $driver === 'mysql' ? '3306' : '5432'));
            $dbConfig['database'] = $helper->ask($input, $output, new Question('Database name: '));
            $dbConfig['username'] = $helper->ask($input, $output, new Question('Database username: '));
            $passQ = new Question('Database password: ');
            $passQ->setHidden(true);
            $passQ->setHiddenFallback(false);
            $dbConfig['password'] = $helper->ask($input, $output, $passQ) ?? '';
        }

        // 5. Write config file
        $configData = [
            'api_key' => $apiKey,
            'encryption_key' => $encryptionKey,
            'api_url' => $apiUrl,
            'database' => $dbConfig,
            'directories' => [],
            'local_path' => 'backups',
            'local_retention_days' => 7,
        ];

        $configPath = getcwd() . '/calmbackup.php';
        file_put_contents($configPath, '<?php' . "\n\nreturn " . var_export($configData, true) . ";\n");
        $output->writeln('');
        $output->writeln("Config written to: <info>{$configPath}</info>");

        // 6. Write recovery key
        $recoveryPath = getcwd() . '/calmbackup-recovery-key.txt';
        $recoveryContent = "CALMBACKUP RECOVERY KEY\n";
        $recoveryContent .= "=======================\n";
        $recoveryContent .= 'Created: ' . date('Y-m-d') . "\n\n";
        $recoveryContent .= "Encryption Key: {$encryptionKey}\n\n";
        $recoveryContent .= "STORE THIS FILE SAFELY. Without this key, your backups\n";
        $recoveryContent .= "CANNOT be recovered. CalmBackup does not have a copy of this key.\n\n";
        $recoveryContent .= "Recommended: Save in your password manager or print and\n";
        $recoveryContent .= "store in a safe location.\n";
        file_put_contents($recoveryPath, $recoveryContent);
        $output->writeln("Recovery key saved to: <info>{$recoveryPath}</info>");

        // 7. Add to .gitignore
        $gitignorePath = getcwd() . '/.gitignore';
        $entries = ['calmbackup.php', 'calmbackup-recovery-key.txt'];
        $existing = file_exists($gitignorePath) ? file_get_contents($gitignorePath) : '';
        $toAdd = [];

        foreach ($entries as $entry) {
            if (! str_contains($existing, $entry)) {
                $toAdd[] = $entry;
            }
        }

        if (! empty($toAdd)) {
            file_put_contents($gitignorePath, $existing . "\n" . implode("\n", $toAdd) . "\n", FILE_APPEND);
            $output->writeln('Added to .gitignore: <info>' . implode(', ', $toAdd) . '</info>');
        }

        // 8. Crontab hint
        $output->writeln('');
        $output->writeln('<comment>⚠  Add this to your crontab for daily backups:</comment>');
        $output->writeln('   0 2 * * * cd ' . getcwd() . ' && vendor/bin/calmbackup run >> /dev/null 2>&1');

        // 9. Run first backup?
        $output->writeln('');
        $runNow = $helper->ask($input, $output, new ConfirmationQuestion('Run your first backup now? (Y/n) ', true));

        if ($runNow) {
            $config = Config::fromFile($configPath);
            $uploader = new Uploader();
            $backup = new CalmBackup($config, $client, $uploader);
            $result = $backup->backup(fn ($msg) => $output->writeln("  {$msg}"));

            if ($result->success) {
                $sizeMb = number_format($result->size / 1024 / 1024, 1);
                $output->writeln('');
                $output->writeln("<info>✓ Backup complete: {$result->filename} ({$sizeMb} MB)</info>");
            } else {
                $output->writeln("<error>✗ {$result->error}</error>");
            }
        }

        return Command::SUCCESS;
    }
}
