<?php

namespace CalmBackup\Backup;

use CalmBackup\Backup\Dumpers\DumperFactory;
use CalmBackup\Backup\Services\ApiClient;
use CalmBackup\Backup\Services\Archiver;
use CalmBackup\Backup\Services\Encryptor;
use CalmBackup\Backup\Services\Pruner;
use CalmBackup\Backup\Services\Uploader;

class CalmBackup
{
    private Archiver $archiver;
    private Encryptor $encryptor;
    private Pruner $pruner;

    public function __construct(
        private Config $config,
        private ApiClient $apiClient,
        private Uploader $uploader,
        ?Archiver $archiver = null,
        ?Encryptor $encryptor = null,
        ?Pruner $pruner = null,
    ) {
        $this->archiver = $archiver ?? new Archiver();
        $this->encryptor = $encryptor ?? new Encryptor($config->encryptionKey);
        $this->pruner = $pruner ?? new Pruner();
    }

    public function backup(callable $onProgress): BackupResult
    {
        $startTime = microtime(true);
        $tmpDir = sys_get_temp_dir() . '/calmbackup-' . uniqid();
        mkdir($tmpDir, 0755, true);

        try {
            // 1. Dump database
            $dumper = DumperFactory::make($this->config->database);
            $dumpPath = $tmpDir . '/' . $dumper->filename();
            $onProgress('Dumping database (' . $this->config->database['driver'] . ')...');
            $dumper->dump($dumpPath);

            // 2. Verify dump
            $onProgress('Verifying dump integrity...');
            if (! $dumper->verify($dumpPath)) {
                throw new \RuntimeException('Dump verification failed');
            }

            // 3. Archive
            $onProgress('Compressing archive...');
            $archivePath = $tmpDir . '/backup.tar.gz';
            $this->archiver->create($dumpPath, $this->config->directories, $archivePath);

            // 4. Encrypt
            $onProgress('Encrypting...');
            $timestamp = date('Y-m-d-His');
            $encryptedFilename = "backup-{$timestamp}.tar.gz.enc";
            $encryptedPath = $tmpDir . '/' . $encryptedFilename;
            $this->encryptor->encrypt($archivePath, $encryptedPath);

            // 5. Move to local backup directory
            if (! is_dir($this->config->localPath)) {
                mkdir($this->config->localPath, 0755, true);
            }
            $localPath = $this->config->localPath . '/' . $encryptedFilename;
            copy($encryptedPath, $localPath);

            $fileSize = filesize($localPath);
            $checksum = hash_file('sha256', $localPath);

            // 6. Upload catch-up
            $this->uploadCatchUp($onProgress);

            // 7. Upload to cloud
            $onProgress('Uploading...');
            $uploadResult = $this->apiClient->requestUploadUrl(
                $encryptedFilename,
                $fileSize,
                $checksum,
                $this->config->database['driver'],
            );

            $this->uploader->upload($localPath, $uploadResult['upload_url']);

            // 8. Confirm
            $onProgress('Confirming upload...');
            $this->apiClient->confirmBackup(
                $uploadResult['backup_id'],
                $fileSize,
                $checksum,
            );

            // 9. Prune old local backups
            $cloudBackups = $this->apiClient->listBackups(1, 100);
            $confirmedFilenames = array_map(fn ($b) => $b['filename'], $cloudBackups['data'] ?? []);
            $this->pruner->prune($this->config->localPath, $this->config->localRetentionDays, $confirmedFilenames);

            $duration = microtime(true) - $startTime;

            return new BackupResult(
                success: true,
                filename: $encryptedFilename,
                size: $fileSize,
                duration: $duration,
            );
        } catch (\Throwable $e) {
            $duration = microtime(true) - $startTime;

            // Check if local backup was at least created
            $localFiles = glob($this->config->localPath . '/*.tar.gz.enc');

            return new BackupResult(
                success: false,
                filename: $encryptedFilename ?? '',
                size: isset($localPath) ? (int) @filesize($localPath) : 0,
                duration: $duration,
                error: $e->getMessage(),
            );
        } finally {
            // Clean up temp dir
            $this->deleteDir($tmpDir);
        }
    }

    /**
     * Restore a backup by ID.
     *
     * If no backupId is provided, returns the list of available backups
     * for the caller to present a picker (throws RuntimeException with guidance).
     */
    public function restore(?string $backupId = null, ?callable $onProgress = null): void
    {
        $onProgress ??= fn (string $msg) => null;

        if (! $backupId) {
            throw new \RuntimeException('No backup ID provided. Call list() first to get available backups.');
        }

        $tmpDir = sys_get_temp_dir() . '/calmbackup-restore-' . uniqid();
        mkdir($tmpDir, 0755, true);

        try {
            // 1. Check if backup file exists locally first
            $backup = $this->apiClient->getBackup($backupId);
            $filename = $backup['filename'];
            $localFile = $this->config->localPath . '/' . $filename;
            $encryptedPath = $tmpDir . '/' . $filename;

            if (file_exists($localFile)) {
                $onProgress('Using local copy...');
                copy($localFile, $encryptedPath);
            } else {
                // 2. Download from cloud
                $onProgress('Downloading from cloud...');
                $this->uploader->download($backup['download_url'], $encryptedPath);
            }

            // 3. Decrypt
            $onProgress('Decrypting...');
            $archivePath = $tmpDir . '/backup.tar.gz';
            $this->encryptor->decrypt($encryptedPath, $archivePath);

            // 4. Extract
            $extractDir = $tmpDir . '/extracted';
            mkdir($extractDir, 0755, true);
            $this->archiver->extract($archivePath, $extractDir);

            // 5. Restore database
            $onProgress('Restoring database...');
            $dumper = DumperFactory::make($this->config->database);
            $dumpPath = $extractDir . '/' . $dumper->filename();
            $dumper->restore($dumpPath);

            // 6. Restore directories
            foreach ($this->config->directories as $dir) {
                $dirName = basename($dir);
                $extractedDir = $extractDir . '/' . $dirName;

                if (is_dir($extractedDir)) {
                    $onProgress("Restoring {$dirName}...");
                    $this->copyDir($extractedDir, $dir);
                }
            }

            $onProgress('Restore complete.');
        } finally {
            // 7. Clean up temp files
            $this->deleteDir($tmpDir);
        }
    }

    /**
     * List local and cloud backups.
     *
     * @return array{local: array, cloud: array}
     */
    public function list(): array
    {
        // Local backups
        $localFiles = glob($this->config->localPath . '/*.tar.gz.enc') ?: [];
        rsort($localFiles);

        $local = [];

        foreach ($localFiles as $file) {
            $local[] = [
                'filename' => basename($file),
                'size' => filesize($file),
                'created_at' => date('c', filemtime($file)),
            ];
        }

        // Cloud backups
        $cloud = [];

        try {
            $result = $this->apiClient->listBackups(1, 20);
            $cloud = $result['data'] ?? [];
            $cloudMeta = $result['meta'] ?? [];
        } catch (\Throwable) {
            $cloudMeta = [];
        }

        return [
            'local' => $local,
            'cloud' => $cloud,
            'cloud_meta' => $cloudMeta,
        ];
    }

    /**
     * Get backup status and health check info.
     */
    public function status(): StatusResult
    {
        // Local backups
        $localFiles = glob($this->config->localPath . '/*.tar.gz.enc') ?: [];
        $localCount = count($localFiles);
        $localSizeBytes = (int) array_sum(array_map('filesize', $localFiles));

        // Latest local backup timestamp
        $lastBackupAt = null;

        if (! empty($localFiles)) {
            rsort($localFiles);
            $lastBackupAt = date('c', filemtime($localFiles[0]));
        }

        // Verify encryption key against latest local backup
        $keyValid = false;

        if (! empty($localFiles)) {
            $keyValid = $this->encryptor->verifyKey($localFiles[0]);
        }

        // Check API connection
        $apiConnected = false;
        $cloudCount = 0;
        $cloudSizeBytes = 0;

        try {
            $account = $this->apiClient->getAccount();
            $apiConnected = true;
            $cloudCount = $account['backup_count'] ?? 0;
            $cloudSizeBytes = $account['storage_used_bytes'] ?? 0;
        } catch (\Throwable) {
            // API not reachable
        }

        return new StatusResult(
            localCount: $localCount,
            localSizeBytes: $localSizeBytes,
            lastBackupAt: $lastBackupAt,
            keyValid: $keyValid,
            apiConnected: $apiConnected,
            cloudCount: $cloudCount,
            cloudSizeBytes: $cloudSizeBytes,
        );
    }

    private function copyDir(string $src, string $dst): void
    {
        if (! is_dir($dst)) {
            mkdir($dst, 0755, true);
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $target = $dst . '/' . substr($item->getPathname(), strlen($src) + 1);

            if ($item->isDir()) {
                if (! is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

    private function uploadCatchUp(callable $onProgress): void
    {
        try {
            $cloudBackups = $this->apiClient->listBackups(1, 100);
            $cloudFilenames = array_map(fn ($b) => $b['filename'], $cloudBackups['data'] ?? []);

            $localFiles = glob($this->config->localPath . '/*.tar.gz.enc');
            sort($localFiles); // oldest first

            foreach ($localFiles as $localFile) {
                $filename = basename($localFile);
                if (in_array($filename, $cloudFilenames, true)) {
                    continue;
                }

                $onProgress("Catching up: uploading {$filename}...");
                $size = filesize($localFile);
                $checksum = hash_file('sha256', $localFile);

                $result = $this->apiClient->requestUploadUrl(
                    $filename, $size, $checksum, $this->config->database['driver'],
                );
                $this->uploader->upload($localFile, $result['upload_url']);
                $this->apiClient->confirmBackup($result['backup_id'], $size, $checksum);
            }
        } catch (\Throwable) {
            // Catch-up failure is non-fatal
        }
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) return;
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
