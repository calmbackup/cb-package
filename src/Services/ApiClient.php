<?php

namespace CalmBackup\Backup\Services;

use CalmBackup\Backup\Exceptions\ApiException;
use CalmBackup\Backup\Exceptions\AuthenticationException;
use CalmBackup\Backup\Exceptions\BillingException;
use CalmBackup\Backup\Exceptions\ConnectionException;
use CalmBackup\Backup\Exceptions\RateLimitException;
use CalmBackup\Backup\Exceptions\ServerException;
use CalmBackup\Backup\Exceptions\SizeLimitException;
use CalmBackup\Backup\Exceptions\ValidationException;

class ApiClient
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $packageVersion,
    ) {}

    public function requestUploadUrl(string $filename, int $size, string $checksum, string $dbDriver): array
    {
        return $this->post('/upload-url', [
            'filename' => $filename,
            'size' => $size,
            'checksum' => $checksum,
            'db_driver' => $dbDriver,
            'package_version' => $this->packageVersion,
        ]);
    }

    public function confirmBackup(string $backupId, int $size, string $checksum): array
    {
        return $this->post("/backups/{$backupId}/confirm", [
            'size' => $size,
            'checksum' => $checksum,
        ]);
    }

    public function listBackups(int $page = 1, int $perPage = 10): array
    {
        return $this->get("/backups?page={$page}&per_page={$perPage}");
    }

    public function getBackup(string $backupId): array
    {
        return $this->get("/backups/{$backupId}");
    }

    public function deleteBackup(string $backupId): array
    {
        return $this->request('DELETE', "/backups/{$backupId}");
    }

    public function getAccount(): array
    {
        return $this->get('/account');
    }

    public function notify(string $event, string $reason = ''): void
    {
        try {
            $payload = [];
            if ($reason !== '') {
                $payload['reason'] = $reason;
            }
            $this->post("/notify/{$event}", $payload);
        } catch (\Throwable) {
            // Notification is best-effort, never block on failure
        }
    }

    protected function buildHeaders(): array
    {
        return [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Backup-Version: ' . $this->packageVersion,
        ];
    }

    protected function buildUrl(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    private function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    private function post(string $path, array $data = []): array
    {
        return $this->request('POST', $path, $data);
    }

    private function request(string $method, string $path, ?array $data = null): array
    {
        $result = $this->executeCurl($method, $this->buildUrl($path), $data);

        return $this->handleResponse($result['status'], $result['body']);
    }

    public function executeCurl(string $method, string $url, ?array $data = null): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $this->buildHeaders(),
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);

        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $body = curl_exec($ch);

        if ($body === false) {
            $error = curl_error($ch);
            curl_close($ch);

            throw new ConnectionException("Could not reach CalmBackup API: {$error}");
        }

        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => $body];
    }

    private function handleResponse(int $status, string $body): array
    {
        $decoded = json_decode($body, true) ?? [];

        if ($status >= 200 && $status < 300) {
            return $decoded;
        }

        $message = $decoded['error'] ?? "API error (HTTP {$status})";

        throw match (true) {
            $status === 401 => new AuthenticationException($message),
            $status === 402 => new BillingException("Payment required: {$message}", $decoded),
            $status === 413 => new SizeLimitException("File size exceeds plan limit: {$message}", $decoded),
            $status === 422 => new ValidationException("Validation error: {$message}", $decoded),
            $status === 429 => new RateLimitException("Rate limited. Retry later.", $decoded),
            $status >= 500 => new ServerException("CalmBackup server error: {$message}", $decoded),
            default => new ApiException($message, $status, $decoded),
        };
    }
}
