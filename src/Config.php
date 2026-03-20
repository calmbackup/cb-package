<?php

namespace CalmBackup\Backup;

class Config
{
    public function __construct(
        public readonly string $apiKey,
        public readonly string $encryptionKey,
        public readonly string $apiUrl,
        public readonly array $database,
        public readonly array $directories,
        public readonly string $localPath,
        public readonly int $localRetentionDays,
    ) {}

    public static function fromFile(string $path): self
    {
        if (! file_exists($path)) {
            throw new \RuntimeException("Config file not found: {$path}");
        }

        $data = require $path;

        return self::fromArray($data);
    }

    public static function fromArray(array $data): self
    {
        if (empty($data['api_key'])) {
            throw new \RuntimeException('Config missing required field: api_key');
        }

        if (empty($data['encryption_key'])) {
            throw new \RuntimeException('Config missing required field: encryption_key');
        }

        if (empty($data['database'])) {
            throw new \RuntimeException('Config missing required field: database');
        }

        return new self(
            apiKey: $data['api_key'],
            encryptionKey: $data['encryption_key'],
            apiUrl: $data['api_url'] ?? 'https://app.calmbackup.com/api/v1',
            database: $data['database'],
            directories: $data['directories'] ?? [],
            localPath: $data['local_path'] ?? 'backups',
            localRetentionDays: $data['local_retention_days'] ?? 7,
        );
    }

    public static function fromLaravel(): self
    {
        $config = config('backup');

        $database = $config['database'];
        if ($database === null) {
            $default = config('database.default');
            $database = config("database.connections.{$default}");
            $database['driver'] = $default;
        }

        return self::fromArray([
            ...$config,
            'database' => $database,
        ]);
    }

    public static function resolve(string $workingDir): self
    {
        if (LaravelDetector::isLaravel()) {
            return self::fromLaravel();
        }

        return self::fromFile($workingDir . '/calmbackup.php');
    }
}
