<?php

namespace Tests\Support;

use App\Services\Security\DnsResolver;

class FakeDnsResolver implements DnsResolver
{
    /** @param  array<string, string[]>  $map host => ips */
    public function __construct(public array $map = [])
    {
    }

    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return $this->map[$host] ?? ($this->map['*'] ?? []);
    }
}
