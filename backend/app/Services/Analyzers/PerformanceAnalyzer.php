<?php

namespace App\Services\Analyzers;

use App\Services\Audit\AuditContext;

/**
 * Performance: puntaje = categoría performance de Lighthouse (mobile).
 * Hallazgos desde opportunities y diagnostics con ahorro relevante.
 */
class PerformanceAnalyzer implements Analyzer
{
    public function analyze(AuditContext $ctx): AnalyzerResult
    {
        $result = new AnalyzerResult('performance');
        $lh = LighthouseReport::make($ctx->lighthouse);
        if (! $lh) {
            $result->meta['lighthouse'] = 'unavailable';

            return $result;
        }
        $result->score = $lh->categoryScore('performance');
        $cfg = config('auditor.performance');
        $minMs = (float) $cfg['min_savings_ms'];
        $minBytes = (float) $cfg['min_savings_bytes'];

        // Imágenes: se agrupan las 4 oportunidades en un solo hallazgo
        $imageAudits = ['uses-optimized-images', 'modern-image-formats', 'uses-responsive-images', 'offscreen-images'];
        $imgBytes = 0;
        $imgMs = 0;
        $imgUrls = [];
        $triggered = [];
        foreach ($imageAudits as $id) {
            if ($lh->failed($id) && ($lh->savingsBytes($id) >= $minBytes || $lh->savingsMs($id) >= $minMs)) {
                $imgBytes = max($imgBytes, $lh->savingsBytes($id));
                $imgMs = max($imgMs, $lh->savingsMs($id));
                $imgUrls = array_merge($imgUrls, $lh->urls($id));
                $triggered[] = $id;
            }
        }
        if ($triggered) {
            $result->add('perf.unoptimized_images', sprintf(
                'Lighthouse estima un ahorro de %s en imágenes (%s). Auditorías: %s.',
                $this->kb($imgBytes), $this->ms($imgMs), implode(', ', $triggered)
            ), ['savings_bytes' => (int) $imgBytes, 'savings_ms' => (int) $imgMs, 'urls' => array_slice(array_values(array_unique($imgUrls)), 0, 5), 'lighthouse_audits' => $triggered], 'lighthouse');
        }

        $opportunities = [
            'unused-javascript' => 'perf.unused_js',
            'unused-css-rules' => 'perf.unused_css',
            'render-blocking-resources' => 'perf.render_blocking',
            'uses-text-compression' => 'perf.no_compression',
        ];
        foreach ($opportunities as $id => $code) {
            if ($lh->failed($id) && ($lh->savingsMs($id) >= $minMs || $lh->savingsBytes($id) >= $minBytes)) {
                $result->add($code, sprintf(
                    'Ahorro estimado: %s%s. Auditoría de Lighthouse: %s.',
                    $this->ms($lh->savingsMs($id)),
                    $lh->savingsBytes($id) > 0 ? ' / '.$this->kb($lh->savingsBytes($id)) : '',
                    $id
                ), ['savings_ms' => (int) $lh->savingsMs($id), 'savings_bytes' => (int) $lh->savingsBytes($id), 'urls' => $lh->urls($id), 'lighthouse_audit' => $id], 'lighthouse');
            }
        }

        if ($lh->failed('uses-long-cache-ttl') && count($lh->items('uses-long-cache-ttl')) > 0) {
            $result->add('perf.no_cache', sprintf('%d recursos sin caché de larga duración.', count($lh->items('uses-long-cache-ttl'))),
                ['resources' => count($lh->items('uses-long-cache-ttl')), 'urls' => $lh->urls('uses-long-cache-ttl'), 'lighthouse_audit' => 'uses-long-cache-ttl'], 'lighthouse');
        }

        $lcp = $lh->numeric('largest-contentful-paint');
        if ($lcp !== null && $lcp > $cfg['lcp_ms']) {
            $result->add('perf.slow_lcp', sprintf('LCP medido: %s (objetivo: menos de %s).', $this->sec($lcp), $this->sec($cfg['lcp_ms'])),
                ['lcp_ms' => (int) round($lcp), 'threshold_ms' => $cfg['lcp_ms']], 'lighthouse');
        }
        $cls = $lh->numeric('cumulative-layout-shift');
        if ($cls !== null && $cls > $cfg['cls']) {
            $result->add('perf.layout_shift', sprintf('CLS medido: %s (objetivo: menos de %s).', number_format($cls, 3, ',', '.'), number_format($cfg['cls'], 1, ',', '.')),
                ['cls' => round($cls, 3), 'threshold' => $cfg['cls']], 'lighthouse');
        }
        $tbt = $lh->numeric('total-blocking-time');
        if ($tbt !== null && $tbt > $cfg['tbt_ms']) {
            $result->add('perf.high_tbt', sprintf('TBT medido: %s (objetivo: menos de %s).', $this->ms($tbt), $this->ms($cfg['tbt_ms'])),
                ['tbt_ms' => (int) round($tbt), 'threshold_ms' => $cfg['tbt_ms']], 'lighthouse');
        }
        $bytes = $lh->numeric('total-byte-weight');
        if ($bytes !== null && $bytes > $cfg['total_bytes']) {
            $result->add('perf.heavy_page', sprintf('Peso total de la página: %s (referencia: menos de %s).', $this->kb($bytes), $this->kb($cfg['total_bytes'])),
                ['total_bytes' => (int) $bytes, 'threshold_bytes' => $cfg['total_bytes']], 'lighthouse');
        }
        if ($lh->failed('server-response-time')) {
            $result->add('perf.slow_server', sprintf('Tiempo de respuesta del servidor: %s.', $this->ms((float) $lh->numeric('server-response-time'))),
                ['ttfb_ms' => (int) round((float) $lh->numeric('server-response-time'))], 'lighthouse');
        }

        $result->meta['metrics'] = [
            'lcp_ms' => $lcp !== null ? (int) round($lcp) : null,
            'cls' => $cls !== null ? round($cls, 3) : null,
            'tbt_ms' => $tbt !== null ? (int) round($tbt) : null,
            'total_bytes' => $bytes !== null ? (int) $bytes : null,
            'fcp_ms' => ($v = $lh->numeric('first-contentful-paint')) !== null ? (int) round($v) : null,
            'speed_index_ms' => ($v = $lh->numeric('speed-index')) !== null ? (int) round($v) : null,
        ];

        return $result;
    }

    private function kb(float $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, ',', '.').' MB'
            : number_format($bytes / 1024, 0, ',', '.').' KB';
    }

    private function ms(float $ms): string
    {
        return $ms >= 1000 ? $this->sec($ms) : number_format($ms, 0, ',', '.').' ms';
    }

    private function sec(float $ms): string
    {
        return number_format($ms / 1000, 1, ',', '.').' s';
    }
}
