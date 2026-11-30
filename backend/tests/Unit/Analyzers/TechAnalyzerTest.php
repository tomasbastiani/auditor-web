<?php

namespace Tests\Unit\Analyzers;

use App\Services\Analyzers\TechAnalyzer;
use Tests\Support\ContextFactory;
use Tests\TestCase;

class TechAnalyzerTest extends TestCase
{
    public function test_detects_technologies_from_html_headers_and_cookies(): void
    {
        $ctx = ContextFactory::make([
            'html_fixture' => 'tech-stack.html',
            'headers' => ['server' => 'nginx/1.24.0', 'cf-ray' => 'abc-EZE', 'x-powered-by' => 'PHP/8.2.1'],
            'cookies' => [['name' => 'laravel_session'], ['name' => 'XSRF-TOKEN']],
        ]);
        $found = (new TechAnalyzer())->detect($ctx);

        foreach (['WordPress', 'jQuery', 'Bootstrap', 'Google Tag Manager', 'Meta Pixel', 'Hotjar', 'Angular', 'Next.js', 'Shopify', 'Nginx', 'Cloudflare', 'PHP', 'Laravel'] as $name) {
            $this->assertArrayHasKey($name, $found, "No detectó {$name}");
        }
        $this->assertSame('6.4.2', $found['WordPress']['version']);
        $this->assertSame('1.12.4', $found['jQuery']['version']);
        $this->assertSame('17.3.0', $found['Angular']['version']);
        $this->assertSame('1.24.0', $found['Nginx']['version']);
        $this->assertArrayNotHasKey('Wix', $found);
        $this->assertArrayNotHasKey('Apache', $found);
    }

    public function test_outdated_jquery_and_analytics_findings(): void
    {
        $r = (new TechAnalyzer())->analyze(ContextFactory::make(['html_fixture' => 'tech-stack.html']));
        $this->assertContains('tech.outdated_jquery', $r->codes());
        $this->assertNotContains('marketing.no_analytics', $r->codes());
        $this->assertNotEmpty($r->meta['tech_stack']);
    }

    public function test_no_analytics_finding_when_nothing_detected(): void
    {
        $r = (new TechAnalyzer())->analyze(ContextFactory::make(['html' => '<html><head><script src="/js/jquery-3.7.1.min.js"></script></head></html>']));
        $this->assertSame(['marketing.no_analytics'], $r->codes());
    }

    public function test_detects_ga4_wix_vue_react_tailwind_litespeed_clarity_linkedin(): void
    {
        $html = '<html><head><meta name="generator" content="Wix.com Website Builder">'
            .'<script async src="https://www.googletagmanager.com/gtag/js?id=G-XYZ"></script>'
            .'<script src="https://www.clarity.ms/tag/abc"></script>'
            .'<script>_linkedin_partner_id = "1";</script>'
            .'<script src="https://cdn.tailwindcss.com"></script>'
            .'<script src="/vendor/vue.global.prod.js"></script>'
            .'<script src="/vendor/react-dom.production.min.js"></script>'
            .'</head><body><div data-reactroot></div></body></html>';
        $found = (new TechAnalyzer())->detect(ContextFactory::make(['html' => $html, 'headers' => ['server' => 'LiteSpeed']]));
        foreach (['Wix', 'Google Analytics 4', 'Microsoft Clarity', 'LinkedIn Insight', 'Tailwind CSS', 'Vue', 'React', 'LiteSpeed'] as $name) {
            $this->assertArrayHasKey($name, $found, "No detectó {$name}");
        }
    }
}
