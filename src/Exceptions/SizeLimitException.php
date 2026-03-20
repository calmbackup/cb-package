<?php

namespace CalmBackup\Backup\Exceptions;

class SizeLimitException extends ApiException
{
    public function __construct(string $message = 'File size exceeds plan limit', ?array $body = null)
    {
        parent::__construct($message, 413, $body);
    }
}
