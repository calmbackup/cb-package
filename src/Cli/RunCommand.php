<?php

namespace CalmBackup\Backup\Cli;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Version;
use CalmBackup\Backup\Services\Uploader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RunCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('run')
            ->setDescription('Create an encrypted backup and upload to CalmBackup');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>CalmBackup</info>');
        $output->writeln(str_repeat('=', 40));

        try {
            $config = Config::resolve(getcwd());
        } catch (\Throwable $e) {
            $output->writeln("<error>{$e->getMessage()}</error>");
            $output->writeln('Run <comment>vendor/bin/calmbackup init</comment> to set up.');

            // Notify if we can determine the API key
            if (str_contains($e->getMessage(), 'encryption_key')) {
                $this->notifyKeyMissing($output);
            }

            return Command::FAILURE;
        }

        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $uploader = new Uploader();
        $backup = new CalmBackup($config, $apiClient, $uploader);

        $result = $backup->backup(function (string $msg) use ($output) {
            $output->writeln($msg);
        });

        if ($result->success) {
            $sizeMb = number_format($result->size / 1024 / 1024, 1);
            $duration = number_format($result->duration, 0);
            $output->writeln('');
            $output->writeln("<info>✓ Backup complete: {$result->filename} ({$sizeMb} MB, {$duration}s)</info>");

            return Command::SUCCESS;
        }

        $output->writeln('');
        $output->writeln("<error>✗ Backup failed: {$result->error}</error>");

        if ($result->size > 0) {
            $output->writeln("<comment>Local backup preserved: {$result->filename}</comment>");
        }

        return Command::FAILURE;
    }

    private function notifyKeyMissing(OutputInterface $output): void
    {
        try {
            // Try to read just the API key from config for notification
            $apiKey = $this->extractApiKey();
            if ($apiKey === null) {
                return;
            }

            $client = new ApiClient($apiKey, 'https://app.calmbackup.com/api/v1', Version::CURRENT);
            $client->notify('key-missing');
        } catch (\Throwable) {
            // Best-effort notification
        }
    }

    private function extractApiKey(): ?string
    {
        // Try environment variable first
        $envKey = getenv('CALMBACKUP_API_KEY') ?: ($_ENV['CALMBACKUP_API_KEY'] ?? null);
        if ($envKey) {
            return $envKey;
        }

        // Try config file
        $configPath = getcwd() . '/calmbackup.php';
        if (file_exists($configPath)) {
            $data = require $configPath;

            return $data['api_key'] ?? null;
        }

        return null;
    }
}
