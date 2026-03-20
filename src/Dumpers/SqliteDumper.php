<?php

namespace CalmBackup\Backup\Dumpers;

class SqliteDumper implements DumperInterface
{
    public function __construct(private string $databasePath) {}

    public function dump(string $outputPath): void
    {
        $escaped = escapeshellarg($this->databasePath);
        $outputEscaped = escapeshellarg($outputPath);

        $result = 0;
        $output = [];
        exec("sqlite3 {$escaped} \".backup {$outputEscaped}\"", $output, $result);

        if ($result !== 0) {
            throw new \RuntimeException('SQLite dump failed: ' . implode("\n", $output));
        }
    }

    public function verify(string $dumpPath): bool
    {
        $escaped = escapeshellarg($dumpPath);
        $output = [];
        exec("sqlite3 {$escaped} \"PRAGMA integrity_check\"", $output);

        return isset($output[0]) && trim($output[0]) === 'ok';
    }

    public function restore(string $dumpPath): void
    {
        if (! copy($dumpPath, $this->databasePath)) {
            throw new \RuntimeException('SQLite restore failed: could not copy dump file');
        }
    }

    public function filename(): string
    {
        return 'database.sqlite';
    }
}
