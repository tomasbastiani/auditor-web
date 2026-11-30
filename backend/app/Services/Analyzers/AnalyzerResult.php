<?php

namespace App\Services\Analyzers;

/**
 * Resultado de un analizador: puntaje de su dimensión (o null) y borradores de hallazgos.
 * Cada hallazgo: ['code', 'technical_detail', 'evidence' => [], 'severity' => ?string, 'source' => 'rule'|'lighthouse'].
 */
class AnalyzerResult
{
    public function __construct(
        public string $dimension,
        public ?int $score = null,
        public array $findings = [],
        public array $meta = [],
    ) {
    }

    public function add(string $code, string $technicalDetail, array $evidence = [], string $source = 'rule', ?string $severity = null): void
    {
        $this->findings[] = [
            'code' => $code,
            'technical_detail' => $technicalDetail,
            'evidence' => $evidence,
            'source' => $source,
            'severity' => $severity,
        ];
    }

    public function codes(): array
    {
        return array_column($this->findings, 'code');
    }
}
