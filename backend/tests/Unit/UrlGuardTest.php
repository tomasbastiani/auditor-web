<?php

namespace Tests\Unit;

use App\Services\Security\SafeHttpClient;
use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class UrlGuardTest extends TestCase
{
    private function guard(array $dns = ['*' => ['93.184.216.34']], bool $allowPrivate = false): UrlGuard
    {
        return new UrlGuard(new FakeDnsResolver($dns), $allowPrivate);
    }

    /** @dataProvider rejectedUrls */
    public function test_rejects_unsafe_urls(string $url): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard()->validate($url);
    }

    public static function rejectedUrls(): array
    {
        return [
            'localhost' => ['http://localhost/'],
            'localhost con puerto' => ['http://localhost:80/admin'],
            'loopback' => ['http://127.0.0.1/'],
            'loopback sin esquema' => ['127.0.0.1'],
            'privada 10' => ['http://10.0.0.5/'],
            'privada 172.16' => ['http://172.20.1.1/'],
            'privada 192.168' => ['https://192.168.1.1/'],
            'metadata cloud' => ['http://169.254.169.254/latest/meta-data'],
            'cgnat' => ['http://100.64.0.1/'],
            'cero' => ['http://0.0.0.0/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 ula' => ['http://[fd00::1]/'],
            'ipv6 link-local' => ['http://[fe80::1]/'],
            'file' => ['file:///etc/passwd'],
            'ftp' => ['ftp://ejemplo.com/'],
            'gopher' => ['gopher://ejemplo.com/'],
            'puerto raro' => ['https://ejemplo.com:8080/'],
            'puerto ssh' => ['http://ejemplo.com:22/'],
            'multicast' => ['http://224.0.0.1/'],
        ];
    }

    public function test_rejects_public_domain_resolving_to_private_ip(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['interno.ejemplo.com' => ['10.1.2.3']])->validate('https://interno.ejemplo.com/');
    }

    public function test_rejects_if_any_resolved_ip_is_private(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['mixto.com' => ['93.184.216.34', '127.0.0.1']])->validate('mixto.com');
    }

    public function test_rejects_unresolvable_domain_with_dns_reason(): void
    {
        try {
            $this->guard(['*' => []])->validate('https://noexiste.test/');
            $this->fail('Debió lanzar excepción');
        } catch (UnsafeUrlException $e) {
            $this->assertSame('dns', $e->reason);
        }
    }

    public function test_accepts_public_domain_and_normalizes(): void
    {
        $g = $this->guard(['www.ejemplo.com' => ['93.184.216.34']]);
        $this->assertSame('https://www.ejemplo.com/', $g->validate('WWW.Ejemplo.com'));
        $this->assertSame('http://www.ejemplo.com/a?b=1', $g->validate('http://www.ejemplo.com/a?b=1#frag'));
        $this->assertSame('https://www.ejemplo.com:443/', $g->validate('https://www.ejemplo.com:443/'));
    }

    public function test_allow_private_hosts_flag_permits_localhost(): void
    {
        $this->assertSame('http://localhost:8080/', $this->guard([], true)->validate('http://localhost:8080/'));
    }

    public function test_revalidates_each_redirect(): void
    {
        $this->app->instance(UrlGuard::class, $this->guard(['publico.com' => ['93.184.216.34']]));
        Http::fake([
            'https://publico.com/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
        ]);

        $this->expectException(UnsafeUrlException::class);
        app(SafeHttpClient::class)->get('https://publico.com/');
    }

    public function test_follows_safe_redirects_up_to_limit(): void
    {
        $this->app->instance(UrlGuard::class, $this->guard());
        Http::fake([
            'https://a.com/' => Http::response('', 301, ['Location' => 'https://www.a.com/']),
            'https://www.a.com/' => Http::response('ok', 200),
        ]);
        $r = app(SafeHttpClient::class)->get('https://a.com/');
        $this->assertSame('https://www.a.com/', $r['final_url']);
        $this->assertSame(['https://a.com/'], $r['chain']);
    }

    public function test_too_many_redirects_is_rejected(): void
    {
        $this->app->instance(UrlGuard::class, $this->guard());
        Http::fake(['*' => Http::response('', 302, ['Location' => '/otra'])]);
        $this->expectException(UnsafeUrlException::class);
        app(SafeHttpClient::class)->get('https://loop.com/');
    }
}
