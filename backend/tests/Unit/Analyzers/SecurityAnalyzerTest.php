<?php

namespace Tests\Unit\Analyzers;

use App\Services\Analyzers\SecurityAnalyzer;
use Tests\Support\ContextFactory;
use Tests\TestCase;

class SecurityAnalyzerTest extends TestCase
{
    private function analyze(array $opts)
    {
        return (new SecurityAnalyzer())->analyze(ContextFactory::make($opts + ['html' => '<html></html>']));
    }

    public function test_well_configured_site_has_no_findings_and_full_score(): void
    {
        $r = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'cookies' => [
            ['name' => 'sess', 'secure' => true, 'httpOnly' => true, 'sameSite' => 'Lax'],
        ]]);
        $this->assertSame([], $r->codes());
        $this->assertSame(100, $r->score);
    }

    public function test_missing_headers_generate_findings(): void
    {
        $codes = $this->analyze(['headers' => []])->codes();
        foreach (['security.missing_hsts', 'security.missing_csp', 'security.missing_frame_protection', 'security.missing_content_type_options', 'security.missing_referrer_policy', 'security.missing_permissions_policy'] as $c) {
            $this->assertContains($c, $codes);
        }
    }

    public function test_frame_ancestors_counts_as_frame_protection(): void
    {
        $h = ContextFactory::secureHeaders();
        $this->assertNotContains('security.missing_frame_protection', $this->analyze(['headers' => $h])->codes());
        $h['content-security-policy'] = "default-src 'self'";
        $this->assertContains('security.missing_frame_protection', $this->analyze(['headers' => $h])->codes());
        $h['x-frame-options'] = 'SAMEORIGIN';
        $this->assertNotContains('security.missing_frame_protection', $this->analyze(['headers' => $h])->codes());
    }

    public function test_http_site_without_https(): void
    {
        $r = (new SecurityAnalyzer())->analyze(ContextFactory::make(['url' => 'http://viejo.test/', 'headers' => ContextFactory::secureHeaders()]));
        $this->assertContains('security.no_https', $r->codes());
        $this->assertNotContains('security.missing_hsts', $r->codes());
    }

    public function test_no_redirect_to_https(): void
    {
        $codes = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'domain' => [
            'https_redirect' => ['http_reachable' => true, 'redirects_to_https' => false, 'location' => null],
        ]])->codes();
        $this->assertSame(['security.no_https_redirect'], $codes);
    }

    public function test_certificate_invalid_and_expiring(): void
    {
        $invalid = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'domain' => ['tls' => ['valid' => false, 'error' => 'Certificado vencido', 'valid_to' => null, 'days_left' => -3, 'issuer' => null]]]);
        $this->assertSame(['security.invalid_certificate'], $invalid->codes());
        $this->assertSame('critical', $invalid->findings[0]['severity']);

        $expiring = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'domain' => ['tls' => ['valid' => true, 'error' => null, 'valid_to' => '2026-12-10', 'days_left' => 10, 'issuer' => 'X']]]);
        $this->assertSame(['security.certificate_expiring'], $expiring->codes());

        $ok = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'domain' => ['tls' => ['valid' => true, 'error' => null, 'valid_to' => '2027-12-10', 'days_left' => 30, 'issuer' => 'X']]]);
        $this->assertSame([], $ok->codes());
    }

    public function test_insecure_cookies(): void
    {
        $r = $this->analyze(['headers' => ContextFactory::secureHeaders() + ['set-cookie' => "a=1; Path=/\nb=2; Secure; HttpOnly; SameSite=Lax"], 'cookies' => [
            ['name' => 'a', 'secure' => false, 'httpOnly' => false, 'sameSite' => 'Lax'],
            ['name' => 'b', 'secure' => true, 'httpOnly' => true, 'sameSite' => 'Lax'],
        ]]);
        $f = collect($r->findings)->firstWhere('code', 'security.insecure_cookies');
        $this->assertNotNull($f);
        $this->assertSame([['name' => 'a', 'missing' => ['Secure', 'HttpOnly', 'SameSite']]], $f['evidence']['cookies']);
    }

    public function test_mixed_content(): void
    {
        $r = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'resources' => [
            ['url' => 'http://cdn.viejo.test/foto.jpg', 'type' => 'image', 'status' => 200],
            ['url' => 'https://cdn.ok.test/app.js', 'type' => 'script', 'status' => 200],
        ]]);
        $this->assertSame(['security.mixed_content'], $r->codes());

        $fromHtml = $this->analyze(['headers' => ContextFactory::secureHeaders(), 'html' => '<img src="http://x.test/a.png">']);
        $this->assertSame(['security.mixed_content'], $fromHtml->codes());
    }

    public function test_server_version_exposed(): void
    {
        $h = ContextFactory::secureHeaders();
        $h['server'] = 'Apache/2.4.41 (Ubuntu)';
        $h['x-powered-by'] = 'PHP/7.4.3';
        $r = $this->analyze(['headers' => $h]);
        $this->assertSame(['security.server_version_exposed'], $r->codes());
        $this->assertSame('Apache/2.4.41 (Ubuntu)', $r->findings[0]['evidence']['headers']['server']);

        $h['server'] = 'nginx';
        unset($h['x-powered-by']);
        $this->assertSame([], $this->analyze(['headers' => $h])->codes());
    }

    public function test_score_is_100_minus_penalties(): void
    {
        $r = $this->analyze(['headers' => []]);
        $p = config('auditor.security_analysis.penalties');
        $expected = 100 - $p['security.missing_hsts'] - $p['security.missing_csp'] - $p['security.missing_frame_protection']
            - $p['security.missing_content_type_options'] - $p['security.missing_referrer_policy'] - $p['security.missing_permissions_policy'];
        $this->assertSame($expected, $r->score);
    }
}
