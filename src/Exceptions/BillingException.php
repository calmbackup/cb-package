<?php

namespace CalmBackup\Backup\Exceptions;

class BillingException extends ApiException
{
    public function __construct(string $message = 'Payment required', ?array $body = null)
    {
        parent::__construct($message, 402, $body);
    }
}
