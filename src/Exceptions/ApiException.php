<?php

namespace CalmBackup\Backup\Exceptions;

class ApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message, $statusCode);
    }
}
