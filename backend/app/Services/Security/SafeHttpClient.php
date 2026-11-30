<?php

namespace App\Services\Security;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP pasivo (solo GET) que sigue redirects manualmente,
 * revalidando cada salto con UrlGuard (máximo configurable, 5 por defecto).
 */
class SafeHttpClient
{
    public function __construct(private UrlGuard $guard)
    {
    }

    /**
     * @return array{response: Response, final_url: string, chain: string[]}
     *
     * @throws UnsafeUrlException|ConnectionException
     */
    public function get(string $url, ?int $timeout = null, bool $validateFirst = true): array
    {
        $max = (int) config('auditor.security.max_redirects', 5);
        $timeout ??= (int) config('auditor.security.http_timeout', 15);
        $current = $validateFirst ? $this->guard->validate($url) : $url;
        $chain = [];

        for ($i = 0; $i <= $max; $i++) {
            $response = Http::withHeaders([
                'User-Agent' => config('auditor.security.user_agent'),
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])
                ->withOptions(['allow_redirects' => false, 'stream' => false])
                ->timeout($timeout)
                ->get($current);

            if ($response->redirect()) {
                $location = $response->header('Location');
                if (! $location) {
                    return ['response' => $response, 'final_url' => $current, 'chain' => $chain];
                }
                $next = $this->resolveRelative($current, $location);
                $chain[] = $current;
                $current = $this->guard->validate($next);

                continue;
            }

            return ['response' => $response, 'final_url' => $current, 'chain' => $chain];
        }

        throw new UnsafeUrlException('El sitio redirige demasiadas veces.', 'redirects');
    }

    public function resolveRelative(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return $p['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $dir = isset($p['path']) ? preg_replace('#/[^/]*$#', '/', $p['path']) : '/';

        return $origin.$dir.$location;
    }
}
