<?php

namespace App\Services\Security;

use RuntimeException;

/** URL rechazada por UrlGuard. El mensaje es apto para mostrar al usuario. */
class UnsafeUrlException extends RuntimeException
{
    public function __construct(string $message, public string $reason = 'blocked')
    {
        parent::__construct($message);
    }
}
