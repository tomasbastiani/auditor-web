<?php

namespace Tests\Support;

use App\Models\Audit;
use App\Services\Audit\AuditContext;
use Tests\TestCase;

/** Arma AuditContext para tests de analizadores, a partir de fixtures. */
class ContextFactory
{
    public static function make(array $opts = []): AuditContext
    {
        $url = $opts['url'] ?? 'https://www.laespiga.test/';
        $audit = new Audit(['url' => $url]);
        $html = $opts['html'] ?? (isset($opts['html_fixture']) ? file_get_contents(TestCase::fixture('html/'.$opts['html_fixture'])) : '<html></html>');
        $browser = array_merge([
            'final_url' => $url,
            'headers' => $opts['headers'] ?? [],
            'cookies' => $opts['cookies'] ?? [],
            'resources' => $opts['resources'] ?? [],
        ], $opts['browser'] ?? []);
        $lighthouse = $opts['lighthouse'] ?? null;
        if (($opts['lighthouse_fixture'] ?? false) === true) {
            $lighthouse = json_decode(file_get_contents(TestCase::fixture('worker/bad/lighthouse.json')), true);
        }
        $domain = array_merge([
            'robots' => ['exists' => true, 'blocks_all' => false, 'sitemaps' => [], 'status' => 200],
            'sitemap' => ['exists' => true, 'url' => $url.'sitemap.xml', 'source' => 'default'],
            'tls' => ['valid' => true, 'valid_to' => '2027-06-01T00:00:00Z', 'days_left' => 180, 'issuer' => 'Test CA', 'error' => null],
            'https_redirect' => ['http_reachable' => true, 'redirects_to_https' => true, 'location' => $url],
        ], $opts['domain'] ?? []);

        return new AuditContext($audit, $browser, $html, $lighthouse, $domain);
    }

    /** Headers de un sitio bien configurado. */
    public static function secureHeaders(): array
    {
        return [
            'strict-transport-security' => 'max-age=31536000; includeSubDomains',
            'content-security-policy' => "default-src 'self'; frame-ancestors 'self'",
            'x-content-type-options' => 'nosniff',
            'referrer-policy' => 'strict-origin-when-cross-origin',
            'permissions-policy' => 'camera=(), microphone=()',
            'server' => 'nginx',
        ];
    }
}
