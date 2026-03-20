<?php

namespace CalmBackup\Backup\Cli;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class StatusCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('status')
            ->setDescription('Health check and status');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = Config::resolve(getcwd());
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $calmBackup = new CalmBackup($config, $apiClient, new Uploader());

        $status = $calmBackup->status();

        $output->writeln('<info>CalmBackup Status</info>');
        $output->writeln(str_repeat('=', 40));

        $localSizeMb = number_format($status->localSizeBytes / 1024 / 1024, 0);
        $output->writeln("Local backups:   {$status->localCount} ({$localSizeMb} MB)");

        if ($status->lastBackupAt) {
            $ago = $this->timeAgo(strtotime($status->lastBackupAt));
            $output->writeln("Last backup:     " . date('M j, H:i', strtotime($status->lastBackupAt)) . " ({$ago})");
        }

        if ($status->localCount > 0) {
            $output->writeln('Encryption key:  ' . ($status->keyValid ? '<info>✓ Valid</info>' : '<error>✗ Key mismatch!</error>'));
        }

        if ($status->apiConnected) {
            $output->writeln('API connection:  <info>✓ Connected</info>');
            $cloudSizeMb = number_format($status->cloudSizeBytes / 1024 / 1024, 0);
            $output->writeln("Cloud backups:   {$status->cloudCount} ({$cloudSizeMb} MB)");
        } else {
            $output->writeln('<error>API connection:  ✗ Could not connect</error>');
        }

        return Command::SUCCESS;
    }

    private function timeAgo(int $timestamp): string
    {
        $diff = time() - $timestamp;

        if ($diff < 3600) {
            return (int) ($diff / 60) . ' minutes ago';
        }

        if ($diff < 86400) {
            return (int) ($diff / 3600) . ' hours ago';
        }

        return (int) ($diff / 86400) . ' days ago';
    }
}
