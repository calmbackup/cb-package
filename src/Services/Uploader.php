<?php

namespace CalmBackup\Backup\Services;

use CalmBackup\Backup\Exceptions\ConnectionException;

class Uploader
{
    public function upload(string $filePath, string $presignedUrl): void
    {
        $fileSize = filesize($filePath);
        $fh = fopen($filePath, 'r');

        if ($fh === false) {
            throw new \RuntimeException("Failed to open file for reading: {$filePath}");
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $presignedUrl,
            CURLOPT_PUT => true,
            CURLOPT_INFILE => $fh,
            CURLOPT_INFILESIZE => $fileSize,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 600,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/octet-stream',
            ],
        ]);

        $result = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($result === false) {
            $error = curl_error($ch);
            curl_close($ch);
            fclose($fh);

            throw new ConnectionException("Upload failed: {$error}");
        }

        curl_close($ch);
        fclose($fh);

        if ($status >= 400) {
            throw new \RuntimeException("Upload failed with HTTP {$status}");
        }
    }

    public function download(string $presignedUrl, string $outputPath): void
    {
        $fh = fopen($outputPath, 'w');

        if ($fh === false) {
            throw new \RuntimeException("Failed to open file for writing: {$outputPath}");
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $presignedUrl,
            CURLOPT_FILE => $fh,
            CURLOPT_TIMEOUT => 600,
            CURLOPT_FOLLOWLOCATION => true,
        ]);

        $result = curl_exec($ch);

        if ($result === false) {
            $error = curl_error($ch);
            curl_close($ch);
            fclose($fh);
            @unlink($outputPath);

            throw new ConnectionException("Download failed: {$error}");
        }

        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fh);

        if ($status >= 400) {
            @unlink($outputPath);

            throw new \RuntimeException("Download failed with HTTP {$status}");
        }
    }
}
