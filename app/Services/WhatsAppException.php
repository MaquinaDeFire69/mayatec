<?php

namespace App\Services;

use RuntimeException;

class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public int $status = 0, public bool $retryable = false)
    {
        parent::__construct($message);
    }
}
