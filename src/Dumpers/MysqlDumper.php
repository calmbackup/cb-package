<?php

namespace CalmBackup\Backup\Dumpers;

class MysqlDumper implements DumperInterface
{
    public function __construct(private array $config) {}

    public function dump(string $outputPath): void
    {
        // Order matters: `2>&1` first duplicates stderr onto the pipe exec() reads,
        // *then* `1>outputPath` redirects only stdout to the dump file — so stderr
        // (warnings/errors) lands in $output for the exception, not inside the dump.
        $cmd = sprintf(
            'mysqldump --single-transaction --routines --triggers -h %s -P %s -u %s %s %s 2>&1 1>%s',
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
        $size = filesize($dumpPath);

        if ($size === false || $size === 0) {
            throw new \RuntimeException('MySQL dump verification failed: dump file is empty or missing');
        }

        $tailLength = min($size, 4096);
        $handle = fopen($dumpPath, 'rb');
        fseek($handle, -$tailLength, SEEK_END);
        $tail = fread($handle, $tailLength);
        fclose($handle);

        if (! str_contains($tail, '-- Dump completed')) {
            throw new \RuntimeException(sprintf(
                'MySQL dump verification failed: no "-- Dump completed" marker in the last %d bytes of a %d-byte dump — likely truncated by a killed process, disk full, or dropped connection',
                $tailLength,
                $size,
            ));
        }

        return true;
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
