<?php

namespace App\Services\Ai;

class AiResponse
{
    public function __construct(
        public ?array $data,
        public int $tokensIn = 0,
        public int $tokensOut = 0,
        public ?string $model = null,
    ) {
    }
}
