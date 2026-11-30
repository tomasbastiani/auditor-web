<?php

namespace App\Services\Audit;

use App\Models\Audit;

/**
 * Todo lo medido para una auditoría: resultado del worker, HTML renderizado,
 * JSON de Lighthouse y chequeos de dominio.
 */
class AuditContext
{
    public function __construct(
        public Audit $audit,
        public array $browser,
        public string $html,
        public ?array $lighthouse,
        public array $domain,
        public ?string $absDir = null,
    ) {
    }

    public function finalUrl(): string
    {
        return $this->browser['final_url'] ?? $this->audit->url;
    }

    public function host(): string
    {
        return (string) parse_url($this->finalUrl(), PHP_URL_HOST);
    }

    /** Headers del documento principal, en minúsculas. */
    public function headers(): array
    {
        $h = $this->browser['headers'] ?? [];
        if (! $h) {
            $h = $this->domain['php_fetch']['headers'] ?? [];
        }

        return array_change_key_case($h, CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        $v = $this->headers()[strtolower($name)] ?? null;

        return $v === null ? null : (string) $v;
    }

    public function cookies(): array
    {
        return $this->browser['cookies'] ?? [];
    }

    public function resources(): array
    {
        return $this->browser['resources'] ?? [];
    }
}
