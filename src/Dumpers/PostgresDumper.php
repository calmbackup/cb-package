<?php

namespace CalmBackup\Backup\Dumpers;

class PostgresDumper implements DumperInterface
{
    public function __construct(private array $config) {}

    public function dump(string $outputPath): void
    {
        $env = empty($this->config['password']) ? '' : 'PGPASSWORD=' . escapeshellarg($this->config['password']) . ' ';

        $cmd = sprintf(
            '%spg_dump --format=custom -h %s -p %s -U %s %s -f %s 2>&1',
            $env,
            escapeshellarg($this->config['host']),
            escapeshellarg((string) $this->config['port']),
            escapeshellarg($this->config['username']),
            escapeshellarg($this->config['database']),
            escapeshellarg($outputPath),
        );

        $result = 0;
        $output = [];
        exec($cmd, $output, $result);

        if ($result !== 0) {
            throw new \RuntimeException('PostgreSQL dump failed: ' . implode("\n", $output));
        }
    }

    public function verify(string $dumpPath): bool
    {
        $result = 0;
        exec('pg_restore --list ' . escapeshellarg($dumpPath) . ' 2>&1', $output, $result);
        return $result === 0;
    }

    public function restore(string $dumpPath): void
    {
        $env = empty($this->config['password']) ? '' : 'PGPASSWORD=' . escapeshellarg($this->config['password']) . ' ';

        $cmd = sprintf(
            '%spg_restore --clean --if-exists -h %s -p %s -U %s -d %s %s 2>&1',
            $env,
            escapeshellarg($this->config['host']),
            escapeshellarg((string) $this->config['port']),
            escapeshellarg($this->config['username']),
            escapeshellarg($this->config['database']),
            escapeshellarg($dumpPath),
        );

        $result = 0;
        $output = [];
        exec($cmd, $output, $result);

        if ($result !== 0) {
            throw new \RuntimeException('PostgreSQL restore failed: ' . implode("\n", $output));
        }
    }

    public function filename(): string
    {
        return 'database.pgdump';
    }
}
