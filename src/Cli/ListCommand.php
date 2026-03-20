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

class ListCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('list-backups')
            ->setDescription('List local and cloud backups');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = Config::resolve(getcwd());
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $calmBackup = new CalmBackup($config, $apiClient, new Uploader());

        $result = $calmBackup->list();

        // Local backups
        $output->writeln("<info>Local Backups ({$config->localPath}):</info>");

        if (empty($result['local'])) {
            $output->writeln('  (none)');
        } else {
            foreach ($result['local'] as $backup) {
                $size = number_format($backup['size'] / 1024 / 1024, 1);
                $date = date('M j, H:i', strtotime($backup['created_at']));
                $output->writeln("  {$backup['filename']}   {$size} MB   {$date}");
            }
        }

        // Cloud backups
        $output->writeln('');
        $output->writeln('<info>Cloud Backups:</info>');

        if (empty($result['cloud'])) {
            $output->writeln('  (none)');
        } else {
            foreach ($result['cloud'] as $backup) {
                $size = number_format($backup['size'] / 1024 / 1024, 1);
                $date = date('M j, H:i', strtotime($backup['created_at']));
                $output->writeln("  {$backup['id']}   {$backup['filename']}   {$size} MB   {$date}");
            }

            $total = $result['cloud_meta']['total'] ?? 0;

            if ($total > 20) {
                $output->writeln("  ... (" . ($total - 20) . " more)");
            }
        }

        return Command::SUCCESS;
    }
}
