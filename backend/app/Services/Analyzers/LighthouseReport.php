<?php

namespace App\Services\Analyzers;

/** Acceso cómodo al JSON de Lighthouse (lhr). */
class LighthouseReport
{
    public function __construct(public array $lhr)
    {
    }

    public static function make(?array $lhr): ?self
    {
        return $lhr && isset($lhr['categories']) ? new self($lhr) : null;
    }

    public function categoryScore(string $id): ?int
    {
        $s = $this->lhr['categories'][$id]['score'] ?? null;

        return $s === null ? null : (int) round($s * 100);
    }

    public function audit(string $id): ?array
    {
        return $this->lhr['audits'][$id] ?? null;
    }

    public function numeric(string $id): ?float
    {
        $v = $this->audit($id)['numericValue'] ?? null;

        return $v === null ? null : (float) $v;
    }

    /** Falló si tiene score < 0.9 (las binarias fallan con 0). Ignora no aplicables/informativas. */
    public function failed(string $id): bool
    {
        $a = $this->audit($id);
        if (! $a) {
            return false;
        }
        if (in_array($a['scoreDisplayMode'] ?? '', ['notApplicable', 'manual', 'informative', 'error'], true)) {
            return false;
        }

        return isset($a['score']) && $a['score'] !== null && $a['score'] < 0.9;
    }

    public function items(string $id): array
    {
        return $this->audit($id)['details']['items'] ?? [];
    }

    public function savingsMs(string $id): float
    {
        $d = $this->audit($id)['details'] ?? [];

        return (float) ($d['overallSavingsMs'] ?? ($this->audit($id)['metricSavings']['LCP'] ?? 0));
    }

    public function savingsBytes(string $id): float
    {
        return (float) ($this->audit($id)['details']['overallSavingsBytes'] ?? 0);
    }

    /** Selectores de ejemplo de una auditoría de accesibilidad. */
    public function selectors(string $id, int $max = 5): array
    {
        $out = [];
        foreach ($this->items($id) as $item) {
            $sel = $item['node']['selector'] ?? null;
            if ($sel) {
                $out[] = HtmlDocument::snippet($sel, 120);
            }
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    public function urls(string $id, int $max = 5): array
    {
        $out = [];
        foreach ($this->items($id) as $item) {
            $u = $item['url'] ?? null;
            if (is_string($u)) {
                $out[] = HtmlDocument::snippet($u, 160);
            }
            if (count($out) >= $max) {
                break;
            }
        }

        return array_values(array_unique($out));
    }
}
