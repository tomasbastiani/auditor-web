<?php

namespace App\Services\Analyzers;

use App\Services\Audit\AuditContext;

/**
 * Seguridad pasiva: HTTPS y redirect, certificado, headers, cookies, contenido mixto
 * y exposición de versiones. Puntaje = 100 − penalizaciones (configurables).
 */
class SecurityAnalyzer implements Analyzer
{
    public function analyze(AuditContext $ctx): AnalyzerResult
    {
        $r = new AnalyzerResult('security');
        $cfg = config('auditor.security_analysis');
        $isHttps = str_starts_with(strtolower($ctx->finalUrl()), 'https://');
        $headers = $ctx->headers();

        // HTTPS y redirect
        if (! $isHttps) {
            $r->add('security.no_https', 'La página final se sirve por http://, sin cifrado.', ['final_url' => $ctx->finalUrl()], 'rule', 'critical');
        } else {
            $redirect = $ctx->domain['https_redirect'] ?? null;
            if ($redirect && ! empty($redirect['http_reachable']) && empty($redirect['redirects_to_https'])) {
                $r->add('security.no_https_redirect', 'http://'.$ctx->host().'/ responde sin redirigir a https.', ['location' => $redirect['location'] ?? null]);
            }
        }

        // Certificado
        $tls = $ctx->domain['tls'] ?? null;
        if ($isHttps && is_array($tls)) {
            if (empty($tls['valid'])) {
                $r->add('security.invalid_certificate', 'Certificado inválido: '.($tls['error'] ?? 'no verificable').'.', [
                    'error' => $tls['error'] ?? null, 'valid_to' => $tls['valid_to'] ?? null,
                ], 'rule', 'critical');
            } elseif (isset($tls['days_left']) && $tls['days_left'] < $cfg['cert_expiry_warning_days']) {
                $r->add('security.certificate_expiring', sprintf('El certificado vence en %d días (%s).', $tls['days_left'], $tls['valid_to'] ?? '?'), [
                    'days_left' => $tls['days_left'], 'valid_to' => $tls['valid_to'] ?? null, 'issuer' => $tls['issuer'] ?? null,
                ]);
            }
        }

        // Headers de seguridad
        $csp = $headers['content-security-policy'] ?? null;
        if ($isHttps && empty($headers['strict-transport-security'])) {
            $r->add('security.missing_hsts', 'Falta el header Strict-Transport-Security.');
        }
        if (empty($csp)) {
            $r->add('security.missing_csp', 'Falta el header Content-Security-Policy.');
        }
        if (empty($headers['x-frame-options']) && ! ($csp && str_contains(strtolower($csp), 'frame-ancestors'))) {
            $r->add('security.missing_frame_protection', 'Faltan X-Frame-Options y la directiva frame-ancestors.');
        }
        if (strtolower(trim((string) ($headers['x-content-type-options'] ?? ''))) !== 'nosniff') {
            $r->add('security.missing_content_type_options', 'Falta X-Content-Type-Options: nosniff.');
        }
        if (empty($headers['referrer-policy'])) {
            $r->add('security.missing_referrer_policy', 'Falta el header Referrer-Policy.');
        }
        if (empty($headers['permissions-policy'])) {
            $r->add('security.missing_permissions_policy', 'Falta el header Permissions-Policy.');
        }

        // Cookies
        $insecure = $this->insecureCookies($ctx, $isHttps);
        if ($insecure) {
            $r->add('security.insecure_cookies', sprintf('%d cookie(s) sin todas las marcas de seguridad.', count($insecure)), ['cookies' => array_slice($insecure, 0, 8)]);
        }

        // Contenido mixto
        if ($isHttps) {
            $mixed = [];
            foreach ($ctx->resources() as $res) {
                $u = $res['url'] ?? '';
                if (str_starts_with(strtolower($u), 'http://')) {
                    $mixed[] = HtmlDocument::snippet($u, 160);
                }
            }
            if (! $mixed) {
                $doc = new HtmlDocument($ctx->html);
                foreach ($doc->all('//img[@src]|//script[@src]|//link[@rel="stylesheet"][@href]|//iframe[@src]') as $el) {
                    $u = $el->getAttribute('src') ?: $el->getAttribute('href');
                    if (str_starts_with(strtolower($u), 'http://')) {
                        $mixed[] = HtmlDocument::snippet($u, 160);
                    }
                }
            }
            if ($mixed) {
                $mixed = array_values(array_unique($mixed));
                $r->add('security.mixed_content', sprintf('%d recurso(s) cargados por http en una página https.', count($mixed)), ['urls' => array_slice($mixed, 0, 5), 'count' => count($mixed)]);
            }
        }

        // Exposición de versiones
        $exposed = [];
        foreach (['server', 'x-powered-by', 'x-aspnet-version', 'x-aspnetmvc-version'] as $h) {
            $v = $headers[$h] ?? null;
            if ($v && preg_match('/\d+\.\d+/', (string) $v)) {
                $exposed[$h] = HtmlDocument::snippet((string) $v, 100);
            }
        }
        if ($exposed) {
            $r->add('security.server_version_exposed', 'Headers con versión: '.implode('; ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($exposed), $exposed)).'.', ['headers' => $exposed]);
        }

        $score = 100;
        foreach ($r->codes() as $code) {
            $score -= (int) ($cfg['penalties'][$code] ?? 0);
        }
        $r->score = max(0, $score);

        return $r;
    }

    private function insecureCookies(AuditContext $ctx, bool $isHttps): array
    {
        $out = [];
        $setCookie = (string) ($ctx->headers()['set-cookie'] ?? '');
        $rawByName = [];
        foreach (preg_split('/\r?\n/', $setCookie) as $line) {
            if (preg_match('/^\s*([^=;\s]+)=/', $line, $m)) {
                $rawByName[$m[1]] = strtolower($line);
            }
        }
        $seen = [];
        foreach ($ctx->cookies() as $c) {
            $name = (string) ($c['name'] ?? '');
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $missing = [];
            if ($isHttps && empty($c['secure'])) {
                $missing[] = 'Secure';
            }
            if (empty($c['httpOnly'])) {
                $missing[] = 'HttpOnly';
            }
            $raw = $rawByName[$name] ?? null;
            $sameSite = $raw !== null ? str_contains($raw, 'samesite=') : (($c['sameSite'] ?? 'None') !== 'None');
            if (! $sameSite) {
                $missing[] = 'SameSite';
            }
            if ($missing) {
                $out[] = ['name' => HtmlDocument::snippet($name, 60), 'missing' => $missing];
            }
        }
        // Cookies vistas solo en el header (sin datos del navegador)
        foreach ($rawByName as $name => $raw) {
            if (isset($seen[$name])) {
                continue;
            }
            $missing = [];
            if ($isHttps && ! str_contains($raw, 'secure')) {
                $missing[] = 'Secure';
            }
            if (! str_contains($raw, 'httponly')) {
                $missing[] = 'HttpOnly';
            }
            if (! str_contains($raw, 'samesite=')) {
                $missing[] = 'SameSite';
            }
            if ($missing) {
                $out[] = ['name' => HtmlDocument::snippet($name, 60), 'missing' => $missing];
            }
        }

        return $out;
    }
}
