<?php

namespace CalmBackup\Backup\Exceptions;

class ValidationException extends ApiException
{
    public function __construct(string $message = 'Validation error', ?array $body = null)
    {
        parent::__construct($message, 422, $body);
    }
}
