<?php

namespace Tests\Support;

use App\Services\Checks\TlsInspector;

class FakeTlsInspector implements TlsInspector
{
    public function __construct(public array $result = ['valid' => true, 'valid_to' => null, 'days_left' => 200, 'issuer' => 'Test CA', 'error' => null])
    {
    }

    public function inspect(string $host): array
    {
        return $this->result;
    }
}
