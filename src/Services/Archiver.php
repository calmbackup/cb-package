<?php

namespace CalmBackup\Backup\Services;

class Archiver
{
    public function create(string $dumpPath, array $directories, string $outputPath): string
    {
        // PharData requires no .gz extension for initial creation
        $tarPath = preg_replace('/\.gz$/', '', $outputPath);

        // Remove existing files to avoid conflicts
        @unlink($tarPath);
        @unlink($outputPath);

        $tar = new \PharData($tarPath);

        // Add database dump at root
        $tar->addFile($dumpPath, basename($dumpPath));

        // Add directories preserving structure
        foreach ($directories as $dirPath) {
            $dirName = basename($dirPath);
            $this->addDirectoryToTar($tar, $dirPath, $dirName);
        }

        // Compress to .tar.gz
        $tar->compress(\Phar::GZ);

        // Clean up the intermediate .tar file
        @unlink($tarPath);

        return $outputPath;
    }

    public function extract(string $archivePath, string $outputDir): array
    {
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        $command = sprintf(
            'tar xzf %s -C %s',
            escapeshellarg($archivePath),
            escapeshellarg($outputDir),
        );

        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new \RuntimeException("Failed to extract archive: $archivePath (exit code: $exitCode)");
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($outputDir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function addDirectoryToTar(\PharData $tar, string $dirPath, string $prefix): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dirPath, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relativePath = $prefix . '/' . substr($file->getPathname(), strlen($dirPath) + 1);
                $tar->addFile($file->getPathname(), $relativePath);
            }
        }
    }
}
