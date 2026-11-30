<?php

namespace App\Support;

/**
 * Agencia del usuario autenticado en la request actual.
 * La fija el middleware SetCurrentAgency; fuera de una request (colas, consola) es null
 * y el global scope no filtra.
 */
class CurrentAgency
{
    private static ?int $id = null;

    public static function set(?int $id): void
    {
        self::$id = $id;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function clear(): void
    {
        self::$id = null;
    }
}
