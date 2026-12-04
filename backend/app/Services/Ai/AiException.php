<?php

namespace App\Services\Ai;

use RuntimeException;

/** Error de la IA. El mensaje nunca incluye la API key ni el contenido enviado. */
class AiException extends RuntimeException
{
    public int $tokensIn = 0;

    public int $tokensOut = 0;

    public static function withUsage(string $message, int $in, int $out): self
    {
        $e = new self($message);
        $e->tokensIn = $in;
        $e->tokensOut = $out;

        return $e;
    }
}
