<?php

namespace CalmBackup\Backup\Exceptions;

class ServerException extends ApiException
{
    public function __construct(string $message = 'CalmBackup server error', ?array $body = null)
    {
        parent::__construct($message, 500, $body);
    }
}
