<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class OtpDeliveryException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
