<?php

namespace App\Services;

use RuntimeException;

class RouteException extends RuntimeException
{
    public function __construct(string $message, public int $httpStatus = 502)
    {
        parent::__construct($message);
    }
}
