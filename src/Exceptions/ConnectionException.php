<?php

namespace CalmBackup\Backup\Exceptions;

class ConnectionException extends \RuntimeException
{
    public function __construct(string $message = 'Could not reach CalmBackup API')
    {
        parent::__construct($message);
    }
}
