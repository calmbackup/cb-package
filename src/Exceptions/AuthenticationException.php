<?php

namespace CalmBackup\Backup\Exceptions;

class AuthenticationException extends ApiException
{
    public function __construct(string $message = 'Invalid API key')
    {
        parent::__construct($message, 401);
    }
}
