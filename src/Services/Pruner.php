<?php

namespace CalmBackup\Backup\Services;

class Pruner
{
    public function prune(string $backupDir, int $retentionDays, array $confirmedFilenames): int
    {
        $deleted = 0;
        $cutoff = time() - ($retentionDays * 86400);

        foreach (glob($backupDir . '/*.tar.gz.enc') as $file) {
            $filename = basename($file);

            if (filemtime($file) >= $cutoff) {
                continue;
            }

            if (! in_array($filename, $confirmedFilenames, true)) {
                continue;
            }

            unlink($file);
            $deleted++;
        }

        return $deleted;
    }
}
