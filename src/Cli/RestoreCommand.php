<?php

namespace CalmBackup\Backup\Cli;

use CalmBackup\Backup\CalmBackup;
use CalmBackup\Backup\Config;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Uploader;
use CalmBackup\Backup\Version;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class RestoreCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('restore')
            ->setDescription('Restore from a backup')
            ->addArgument('backup-id', InputArgument::OPTIONAL, 'Backup ID to restore');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = Config::resolve(getcwd());
        $apiClient = new ApiClient($config->apiKey, $config->apiUrl, Version::CURRENT);
        $uploader = new Uploader();
        $calmBackup = new CalmBackup($config, $apiClient, $uploader);

        $backupId = $input->getArgument('backup-id');

        // If no ID, show picker
        if (! $backupId) {
            $result = $apiClient->listBackups(1, 10);

            if (empty($result['data'])) {
                $output->writeln('<error>No backups found.</error>');

                return Command::FAILURE;
            }

            $choices = [];

            foreach ($result['data'] as $b) {
                $size = number_format($b['size'] / 1024 / 1024, 1);
                $date = date('M j, H:i', strtotime($b['created_at']));
                $choices[$b['id']] = "{$b['filename']} ({$size} MB, {$date})";
            }

            $helper = $this->getHelper('question');
            $q = new ChoiceQuestion('Select a backup to restore:', $choices);
            $backupId = $helper->ask($input, $output, $q);
        }

        // Confirm
        $helper = $this->getHelper('question');
        $confirm = $helper->ask($input, $output, new ConfirmationQuestion(
            '<comment>⚠  This will REPLACE the current database. Continue? (y/N) </comment>',
            false,
        ));

        if (! $confirm) {
            $output->writeln('Cancelled.');

            return Command::SUCCESS;
        }

        $calmBackup->restore($backupId, function (string $msg) use ($output) {
            $output->writeln($msg);
        });

        $output->writeln('');
        $output->writeln('<info>✓ Restore complete.</info>');

        return Command::SUCCESS;
    }
}
