<?php

return [
    'api_key' => env('CALMBACKUP_API_KEY'),
    'encryption_key' => env('CALMBACKUP_ENCRYPTION_KEY'),
    'api_url' => env('CALMBACKUP_API_URL', 'https://app.calmbackup.com/api/v1'),
    'database' => null, // Auto-detected from Laravel config
    'directories' => [
        // storage_path('app/public'),
    ],
    'local_path' => storage_path('app/private/backups'),
    'local_retention_days' => 7,
];
