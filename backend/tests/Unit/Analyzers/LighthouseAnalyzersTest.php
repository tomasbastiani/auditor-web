<?php

namespace Tests\Unit\Analyzers;

use App\Services\Analyzers\AccessibilityAnalyzer;
use App\Services\Analyzers\PerformanceAnalyzer;
use Tests\Support\ContextFactory;
use Tests\TestCase;

/** Mapeo de un JSON de Lighthouse real (fixture) a hallazgos y puntajes. */
class LighthouseAnalyzersTest extends TestCase
{
    public function test_performance_mapping_from_fixture(): void
    {
        $r = (new PerformanceAnalyzer())->analyze(ContextFactory::make(['lighthouse_fixture' => true]));

        $this->assertSame(68, $r->score);
        $codes = $r->codes();
        foreach (['perf.unoptimized_images', 'perf.render_blocking', 'perf.no_cache', 'perf.slow_lcp', 'perf.heavy_page', 'perf.no_compression', 'perf.unused_css'] as $c) {
            $this->assertContains($c, $codes, "Falta {$c}");
        }
        // En el fixture no hay JS sin usar, ni CLS ni TBT altos
        $this->assertNotContains('perf.unused_js', $codes);
        $this->assertNotContains('perf.layout_shift', $codes);
        $this->assertNotContains('perf.high_tbt', $codes);

        $img = collect($r->findings)->firstWhere('code', 'perf.unoptimized_images');
        $this->assertSame('lighthouse', $img['source']);
        $this->assertGreaterThan(1000000, $img['evidence']['savings_bytes']);
        $this->assertNotEmpty($img['evidence']['urls']);
        $this->assertArrayHasKey('lcp_ms', $r->meta['metrics']);
    }

    public function test_accessibility_mapping_groups_by_type(): void
    {
        $r = (new AccessibilityAnalyzer())->analyze(ContextFactory::make(['lighthouse_fixture' => true]));

        $this->assertSame(41, $r->score);
        $codes = $r->codes();
        foreach (['a11y.color_contrast', 'a11y.form_labels', 'a11y.button_names', 'a11y.link_names', 'a11y.image_alt', 'a11y.html_lang'] as $c) {
            $this->assertContains($c, $codes, "Falta {$c}");
        }
        $this->assertSame(count($codes), count(array_unique($codes)), 'Los hallazgos deben agruparse por tipo');
        $alt = collect($r->findings)->firstWhere('code', 'a11y.image_alt');
        $this->assertSame(3, $alt['evidence']['count']);
        $this->assertNotEmpty($alt['evidence']['selectors']);
    }

    public function test_without_lighthouse_scores_are_null(): void
    {
        $this->assertNull((new PerformanceAnalyzer())->analyze(ContextFactory::make())->score);
        $this->assertNull((new AccessibilityAnalyzer())->analyze(ContextFactory::make())->score);
    }
}
