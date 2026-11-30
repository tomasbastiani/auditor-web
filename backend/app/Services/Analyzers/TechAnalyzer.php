<?php

namespace App\Services\Analyzers;

use App\Services\Audit\AuditContext;

/**
 * Tecnologías y marketing por firmas propias (config/tech_signatures.php). Sin puntaje.
 * Hallazgos: sin analítica y jQuery con versión vieja.
 */
class TechAnalyzer implements Analyzer
{
    public function analyze(AuditContext $ctx): AnalyzerResult
    {
        $r = new AnalyzerResult('tech');
        $detected = $this->detect($ctx);
        $r->meta['tech_stack'] = array_values(array_map(fn ($d) => array_diff_key($d, ['analytics' => 1]), $detected));

        $hasAnalytics = (bool) array_filter($detected, fn ($d) => ! empty($d['analytics']));
        if (! $hasAnalytics) {
            $r->add('marketing.no_analytics', 'No se detectó Google Analytics, Google Tag Manager, Meta Pixel, LinkedIn Insight, Hotjar ni Microsoft Clarity.', [
                'checked' => array_keys(array_filter(config('tech_signatures'), fn ($s) => ! empty($s['analytics']))),
            ]);
        }

        $jq = $detected['jQuery'] ?? null;
        $min = config('auditor.tech.old_jquery_below', '3.5.0');
        if ($jq && ! empty($jq['version']) && version_compare($jq['version'], $min, '<')) {
            $r->add('tech.outdated_jquery', sprintf('jQuery %s detectado (versiones anteriores a %s tienen vulnerabilidades conocidas).', $jq['version'], $min), [
                'version' => $jq['version'], 'evidence' => $jq['evidence'],
            ]);
        }

        return $r;
    }

    /** @return array<string, array{name: string, category: string, confidence: int, evidence: string, version: ?string, analytics: bool}> */
    public function detect(AuditContext $ctx): array
    {
        $html = $ctx->html;
        $headers = $ctx->headers();
        $cookieNames = array_values(array_unique(array_filter(array_map(fn ($c) => $c['name'] ?? null, $ctx->cookies()))));
        $setCookie = (string) ($headers['set-cookie'] ?? '');
        if (preg_match_all('/(?:^|\n)\s*([^=;\s]+)=/', $setCookie, $m)) {
            $cookieNames = array_values(array_unique(array_merge($cookieNames, $m[1])));
        }
        $scripts = [];
        foreach ($ctx->resources() as $res) {
            if (($res['type'] ?? '') === 'script' && ! empty($res['url'])) {
                $scripts[] = $res['url'];
            }
        }
        $doc = new HtmlDocument($html);
        foreach ($doc->all('//script[@src]') as $s) {
            $scripts[] = $s->getAttribute('src');
        }
        $scripts = array_values(array_unique($scripts));
        $generator = (string) $doc->meta('generator');

        $found = [];
        foreach (config('tech_signatures', []) as $name => $sig) {
            $hit = null;
            $version = null;
            $check = function (string $pattern, string $subject, string $where) use (&$hit, &$version) {
                if (@preg_match('~'.$pattern.'~i', $subject, $mm)) {
                    $hit ??= $where;
                    if (! empty($mm['version'])) {
                        $version ??= $mm['version'];
                    }

                    return true;
                }

                return false;
            };

            foreach ($sig['generator'] ?? [] as $p) {
                if ($generator !== '') {
                    $check($p, $generator, 'meta generator "'.HtmlDocument::snippet($generator, 60).'"');
                }
            }
            foreach ($sig['headers'] ?? [] as $h => $p) {
                if (isset($headers[$h])) {
                    $check($p, (string) $headers[$h], "header {$h}");
                }
            }
            foreach ($sig['cookies'] ?? [] as $p) {
                foreach ($cookieNames as $cn) {
                    if ($check($p, $cn, 'cookie '.HtmlDocument::snippet($cn, 40))) {
                        break;
                    }
                }
            }
            foreach ($sig['scripts'] ?? [] as $p) {
                foreach ($scripts as $src) {
                    if ($check($p, $src, 'script '.HtmlDocument::snippet(basename(parse_url($src, PHP_URL_PATH) ?: $src), 60))) {
                        break;
                    }
                }
            }
            foreach ($sig['html'] ?? [] as $p) {
                $check($p, $html, 'código HTML');
            }

            if ($hit) {
                $found[$name] = [
                    'name' => $name,
                    'category' => $sig['category'],
                    'confidence' => (int) $sig['confidence'],
                    'evidence' => $hit,
                    'version' => $version,
                    'analytics' => ! empty($sig['analytics']),
                ];
            }
        }

        return $found;
    }
}
