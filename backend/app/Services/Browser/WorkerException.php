<?php

namespace App\Services\Browser;

use RuntimeException;

/** Error del worker de navegador. El mensaje es apto para mostrar al usuario. */
class WorkerException extends RuntimeException
{
    public function __construct(string $message, public string $errorCode = 'error')
    {
        parent::__construct($message);
    }
}
