<?php

namespace CalmBackup\Backup\Exceptions;

class RateLimitException extends ApiException
{
    public function __construct(string $message = 'Rate limited', ?array $body = null)
    {
        parent::__construct($message, 429, $body);
    }
}
