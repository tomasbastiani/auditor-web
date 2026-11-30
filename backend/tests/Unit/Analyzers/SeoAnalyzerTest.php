<?php

namespace Tests\Unit\Analyzers;

use App\Services\Analyzers\SeoAnalyzer;
use Tests\Support\ContextFactory;
use Tests\TestCase;

class SeoAnalyzerTest extends TestCase
{
    private function codes(array $opts): array
    {
        return (new SeoAnalyzer())->analyze(ContextFactory::make($opts))->codes();
    }

    public function test_good_page_generates_no_seo_findings(): void
    {
        $this->assertSame([], $this->codes(['html_fixture' => 'seo-good.html']));
    }

    public function test_bad_page_generates_expected_findings(): void
    {
        $codes = $this->codes(['html_fixture' => 'seo-bad.html']);
        foreach ([
            'seo.title_length', 'seo.meta_description_length', 'seo.h1_count', 'seo.heading_hierarchy',
            'seo.images_missing_alt', 'seo.canonical_other_domain', 'seo.missing_lang', 'seo.missing_open_graph',
            'seo.missing_twitter_card', 'seo.missing_structured_data', 'seo.noindex',
        ] as $expected) {
            $this->assertContains($expected, $codes, "Falta {$expected}");
        }
        $this->assertNotContains('seo.missing_title', $codes);
        $this->assertNotContains('seo.missing_meta_description', $codes);
        $this->assertNotContains('seo.missing_canonical', $codes);
    }

    public function test_missing_title_description_and_canonical(): void
    {
        $codes = $this->codes(['html' => '<html lang="es"><head></head><body><h1>x</h1></body></html>']);
        $this->assertContains('seo.missing_title', $codes);
        $this->assertContains('seo.missing_meta_description', $codes);
        $this->assertContains('seo.missing_canonical', $codes);
        $this->assertNotContains('seo.title_length', $codes);
    }

    public function test_images_missing_alt_evidence_counts(): void
    {
        $r = (new SeoAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'seo-bad.html']));
        $f = collect($r->findings)->firstWhere('code', 'seo.images_missing_alt');
        $this->assertSame(2, $f['evidence']['count']);
        $this->assertSame(3, $f['evidence']['total']);
        $this->assertSame(['/a.jpg', '/b.jpg'], $f['evidence']['examples']);
    }

    public function test_robots_and_sitemap_checks(): void
    {
        $codes = $this->codes(['html_fixture' => 'seo-good.html', 'domain' => [
            'robots' => ['exists' => false, 'blocks_all' => false, 'sitemaps' => [], 'status' => 404],
            'sitemap' => ['exists' => false, 'url' => null, 'source' => null],
        ]]);
        $this->assertContains('seo.missing_robots_txt', $codes);
        $this->assertContains('seo.missing_sitemap', $codes);

        $r = (new SeoAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'seo-good.html', 'domain' => [
            'robots' => ['exists' => true, 'blocks_all' => true, 'sitemaps' => [], 'status' => 200],
        ]]));
        $this->assertSame(['seo.robots_blocks_all'], $r->codes());
        $this->assertSame('critical', $r->findings[0]['severity']);
    }

    public function test_noindex_via_header(): void
    {
        $codes = $this->codes(['html_fixture' => 'seo-good.html', 'headers' => ['x-robots-tag' => 'noindex']]);
        $this->assertSame(['seo.noindex'], $codes);
    }

    public function test_canonical_same_domain_with_www_is_ok(): void
    {
        $html = str_replace('https://www.laespiga.test/', 'https://laespiga.test/', file_get_contents(self::fixture('html/seo-good.html')));
        $this->assertSame([], $this->codes(['html' => $html]));
    }

    public function test_score_blends_lighthouse_and_own_checks(): void
    {
        $good = (new SeoAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'seo-good.html']));
        $this->assertSame(100, $good->score);

        $lh = ['categories' => ['seo' => ['score' => 0.6]], 'audits' => []];
        $mixed = (new SeoAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'seo-good.html', 'lighthouse' => $lh]));
        $this->assertSame(80, $mixed->score); // (60*50 + 100*50) / 100

        $bad = (new SeoAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'seo-bad.html']));
        $this->assertLessThan(40, $bad->score);
    }

    public function test_robots_blocks_all_parser(): void
    {
        $checks = app(\App\Services\Checks\DomainChecks::class);
        $this->assertTrue($checks->robotsBlocksAll("User-agent: *\nDisallow: /"));
        $this->assertFalse($checks->robotsBlocksAll("User-agent: *\nDisallow: /admin"));
        $this->assertFalse($checks->robotsBlocksAll("User-agent: *\nDisallow:"));
        $this->assertFalse($checks->robotsBlocksAll("User-agent: BadBot\nDisallow: /"));
    }
}
