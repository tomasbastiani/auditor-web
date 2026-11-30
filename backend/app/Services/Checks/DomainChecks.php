<?php

namespace App\Services\Checks;

use App\Services\Security\SafeHttpClient;
use App\Services\Security\UnsafeUrlException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Chequeos de dominio pasivos: robots.txt, sitemap.xml, certificado TLS y redirect http→https.
 */
class DomainChecks
{
    public function __construct(private SafeHttpClient $http, private TlsInspector $tls)
    {
    }

    public function run(string $finalUrl): array
    {
        $p = parse_url($finalUrl);
        $host = $p['host'];
        $origin = $p['scheme'].'://'.$host;

        $robots = $this->robots($origin);
        $sitemap = $this->sitemap($origin, $robots['sitemaps']);

        return [
            'host' => $host,
            'scheme' => $p['scheme'],
            'robots' => $robots,
            'sitemap' => $sitemap,
            'tls' => $p['scheme'] === 'https' || $this->httpsAvailable($host) ? $this->tls->inspect($host) : null,
            'https_redirect' => $this->httpsRedirect($host),
        ];
    }

    public function robots(string $origin): array
    {
        $out = ['exists' => false, 'blocks_all' => false, 'sitemaps' => [], 'status' => null];
        try {
            $r = $this->http->get($origin.'/robots.txt', 10);
            $res = $r['response'];
            $out['status'] = $res->status();
            $type = strtolower((string) $res->header('Content-Type'));
            if ($res->successful() && ! str_contains($type, 'html')) {
                $body = substr($res->body(), 0, 500000);
                $out['exists'] = true;
                $out['blocks_all'] = $this->robotsBlocksAll($body);
                if (preg_match_all('/^\s*sitemap:\s*(\S+)/im', $body, $m)) {
                    $out['sitemaps'] = array_slice(array_values(array_unique($m[1])), 0, 10);
                }
            }
        } catch (UnsafeUrlException|Throwable) {
            // sin robots.txt accesible
        }

        return $out;
    }

    public function robotsBlocksAll(string $body): bool
    {
        $agent = null;
        $groups = [];
        foreach (preg_split('/\r?\n/', $body) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '') {
                continue;
            }
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $agent = trim($m[1]);
                $groups[$agent] ??= [];

                continue;
            }
            if ($agent !== null && preg_match('/^(dis)?allow:\s*(.*)$/i', $line, $m)) {
                $groups[$agent][] = [strtolower($m[1] ?? '') === 'dis' ? 'disallow' : 'allow', trim($m[2])];
            }
        }
        $rules = $groups['*'] ?? [];
        $blocksRoot = false;
        foreach ($rules as [$type, $path]) {
            if ($type === 'disallow' && $path === '/') {
                $blocksRoot = true;
            }
            if ($type === 'allow' && $path === '/') {
                return false;
            }
        }

        return $blocksRoot;
    }

    public function sitemap(string $origin, array $fromRobots): array
    {
        $candidates = array_merge($fromRobots, [$origin.'/sitemap.xml', $origin.'/sitemap_index.xml']);
        foreach (array_slice(array_unique($candidates), 0, 4) as $url) {
            try {
                $r = $this->http->get($url, 10);
                $res = $r['response'];
                $body = substr($res->body(), 0, 200000);
                if ($res->successful() && (str_contains($body, '<urlset') || str_contains($body, '<sitemapindex'))) {
                    return ['exists' => true, 'url' => $url, 'source' => in_array($url, $fromRobots, true) ? 'robots' : 'default'];
                }
            } catch (Throwable) {
                continue;
            }
        }

        return ['exists' => false, 'url' => null, 'source' => null];
    }

    public function httpsRedirect(string $host): array
    {
        $out = ['http_reachable' => false, 'redirects_to_https' => false, 'location' => null];
        try {
            $res = Http::withHeaders(['User-Agent' => config('auditor.security.user_agent')])
                ->withOptions(['allow_redirects' => false])
                ->timeout(10)
                ->get('http://'.$host.'/');
            $out['http_reachable'] = true;
            if ($res->redirect()) {
                $loc = (string) $res->header('Location');
                $out['location'] = substr($loc, 0, 300);
                $out['redirects_to_https'] = str_starts_with(strtolower($loc), 'https://');
            }
        } catch (Throwable) {
            // http no disponible
        }

        return $out;
    }

    private function httpsAvailable(string $host): bool
    {
        try {
            Http::withOptions(['allow_redirects' => false])->timeout(8)->head('https://'.$host.'/');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
