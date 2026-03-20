<?php

namespace CalmBackup\Backup\Exceptions;

class DecryptionFailedException extends \RuntimeException
{
    public function __construct(string $message = 'Decryption failed. Is your encryption key correct?')
    {
        parent::__construct($message);
    }
}
