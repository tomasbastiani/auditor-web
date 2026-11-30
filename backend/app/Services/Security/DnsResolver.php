<?php

namespace App\Services\Security;

interface DnsResolver
{
    /**
     * Resuelve un host a la lista de IPs (v4 y v6). Lista vacía si no resuelve.
     *
     * @return string[]
     */
    public function resolve(string $host): array;
}
