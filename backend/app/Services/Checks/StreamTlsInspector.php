<?php

namespace App\Services\Checks;

/**
 * Lee el certificado TLS del puerto 443 (solo lectura del handshake, auditoría pasiva).
 */
class StreamTlsInspector implements TlsInspector
{
    public function inspect(string $host): array
    {
        $result = ['valid' => false, 'valid_to' => null, 'days_left' => null, 'issuer' => null, 'error' => null];

        $verified = $this->connect($host, true);
        $cert = $verified['cert'] ?? null;
        if (! $cert) {
            // Reintentar sin verificar para poder informar fechas aunque sea inválido
            $unverified = $this->connect($host, false);
            $cert = $unverified['cert'] ?? null;
            $result['error'] = $verified['error'] ?? 'No se pudo verificar el certificado';
            if (! $cert) {
                return $result;
            }
        } else {
            $result['valid'] = true;
        }

        $info = openssl_x509_parse($cert);
        if ($info) {
            $validTo = (int) ($info['validTo_time_t'] ?? 0);
            $result['valid_to'] = $validTo ? date('c', $validTo) : null;
            $result['days_left'] = $validTo ? (int) floor(($validTo - time()) / 86400) : null;
            $result['issuer'] = $info['issuer']['O'] ?? ($info['issuer']['CN'] ?? null);
            if ($result['days_left'] !== null && $result['days_left'] < 0) {
                $result['valid'] = false;
                $result['error'] = 'Certificado vencido';
            }
        }

        return $result;
    }

    private function connect(string $host, bool $verify): array
    {
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (! $client) {
            return ['cert' => null, 'error' => $errstr ?: 'Sin conexión segura en el puerto 443'];
        }
        $params = stream_context_get_params($client);
        fclose($client);

        return ['cert' => $params['options']['ssl']['peer_certificate'] ?? null, 'error' => null];
    }
}
