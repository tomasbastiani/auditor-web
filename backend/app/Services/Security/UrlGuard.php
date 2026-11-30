<?php

namespace App\Services\Security;

/**
 * Protección contra SSRF (sección 6.1 del SPEC).
 * Normaliza la URL y rechaza esquemas no http/https, puertos raros y hosts
 * que resuelvan a IPs loopback, privadas, link-local, CGNAT, multicast o reservadas.
 */
class UrlGuard
{
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
    ];

    private const BLOCKED_V6 = [
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '100::/64', '2001:db8::/32',
        'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    public function __construct(private DnsResolver $dns, private ?bool $allowPrivate = null)
    {
        $this->allowPrivate ??= (bool) config('auditor.security.allow_private_hosts');
    }

    /** Agrega https:// si falta, normaliza host y quita el fragmento. */
    public function normalize(string $input): string
    {
        $url = trim($input);
        if ($url === '') {
            throw new UnsafeUrlException('Ingresá la dirección del sitio.', 'invalid');
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            throw new UnsafeUrlException('La dirección ingresada no es válida.', 'invalid');
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Solo se pueden auditar direcciones http o https.', 'scheme');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('La dirección no puede incluir usuario o contraseña.', 'invalid');
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        $port = $parts['port'] ?? null;
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $scheme.'://'.$host.($port ? ':'.$port : '').($path === '' ? '/' : $path).$query;
    }

    /**
     * Valida la URL completa (esquema, puerto, DNS). Devuelve la URL normalizada.
     *
     * @throws UnsafeUrlException
     */
    public function validate(string $input): string
    {
        $url = $this->normalize($input);
        $parts = parse_url($url);
        $port = $parts['port'] ?? null;
        $allowedPorts = config('auditor.security.allowed_ports', [80, 443]);
        if ($port !== null && ! in_array((int) $port, $allowedPorts, true) && ! $this->allowPrivate) {
            throw new UnsafeUrlException('Solo se permiten los puertos estándar (80 y 443).', 'port');
        }

        $host = trim($parts['host'], '[]');

        if ($this->allowPrivate) {
            return $url;
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new UnsafeUrlException('No se pueden auditar direcciones locales o de redes privadas.', 'private');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->dns->resolve($host);
        if (empty($ips)) {
            throw new UnsafeUrlException('No encontramos el dominio. Revisá que esté bien escrito.', 'dns');
        }
        foreach ($ips as $ip) {
            if ($this->isBlockedIp($ip)) {
                throw new UnsafeUrlException('No se pueden auditar direcciones locales o de redes privadas.', 'private');
            }
        }

        return $url;
    }

    public function isBlockedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (self::BLOCKED_V4 as $cidr) {
                if ($this->inCidr($ip, $cidr)) {
                    return true;
                }
            }

            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // IPv4 mapeada (::ffff:a.b.c.d): validar la v4
            if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
                return $this->isBlockedIp($m[1]);
            }
            foreach (self::BLOCKED_V6 as $cidr) {
                if ($this->inCidr($ip, $cidr)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    private function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if (substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;

        return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
    }
}
