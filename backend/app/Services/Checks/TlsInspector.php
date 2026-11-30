<?php

namespace App\Services\Checks;

interface TlsInspector
{
    /**
     * @return array{valid: bool, valid_to: ?string, days_left: ?int, issuer: ?string, error: ?string}
     */
    public function inspect(string $host): array;
}
