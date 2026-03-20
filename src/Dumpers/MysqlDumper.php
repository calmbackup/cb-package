<?php

namespace CalmBackup\Backup\Dumpers;

class MysqlDumper implements DumperInterface
{
    public function __construct(private array $config) {}

    public function dump(string $outputPath): void
    {
        $cmd = sprintf(
            'mysqldump --single-transaction --routines --triggers -h %s -P %s -u %s %s %s > %s 2>&1',
            escapeshellarg($this->config['host']),
            escapeshellarg((string) $this->config['port']),
            escapeshellarg($this->config['username']),
            empty($this->config['password']) ? '' : '-p' . escapeshellarg($this->config['password']),
            escapeshellarg($this->config['database']),
            escapeshellarg($outputPath),
        );

        $result = 0;
        $output = [];
        exec($cmd, $output, $result);

        if ($result !== 0) {
            throw new \RuntimeException('MySQL dump failed: ' . implode("\n", $output));
        }
    }

    public function verify(string $dumpPath): bool
    {
        $content = file_get_contents($dumpPath);
        return str_contains($content, '-- Dump completed');
    }

    public function restore(string $dumpPath): void
    {
        $cmd = sprintf(
            'mysql -h %s -P %s -u %s %s %s < %s 2>&1',
            escapeshellarg($this->config['host']),
            escapeshellarg((string) $this->config['port']),
            escapeshellarg($this->config['username']),
            empty($this->config['password']) ? '' : '-p' . escapeshellarg($this->config['password']),
            escapeshellarg($this->config['database']),
            escapeshellarg($dumpPath),
        );

        $result = 0;
        $output = [];
        exec($cmd, $output, $result);

        if ($result !== 0) {
            throw new \RuntimeException('MySQL restore failed: ' . implode("\n", $output));
        }
    }

    public function filename(): string
    {
        return 'database.sql';
    }
}
