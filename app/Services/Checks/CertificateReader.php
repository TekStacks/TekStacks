<?php

namespace App\Services\Checks;

use App\Support\PublicAddress;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Reads the certificate a host serves on port 443. Only public addresses are dialed: a hostname typed by a tenant must
 * not reach the servers' own private network.
 */
class CertificateReader
{
    /**
     * @return array{expires: Carbon, issuer: string, names: list<string>}
     *
     * @throws RuntimeException with words fit to show
     */
    public function read(string $hostname): array
    {
        if (! preg_match('/^(?=.{1,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/i', $hostname)) {
            throw new RuntimeException("{$hostname} is not a hostname that can be checked.");
        }
        $ip = gethostbyname($hostname);
        if ($ip === $hostname || ! PublicAddress::isPublicIp($ip)) {
            throw new RuntimeException("{$hostname} does not resolve to a public address.");
        }

        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true, 'peer_name' => $hostname, 'SNI_enabled' => true,
            'verify_peer' => false, 'verify_peer_name' => false,   // read it even when it is wrong, to say what is wrong
        ]]);
        $socket = @stream_socket_client("ssl://{$ip}:443", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException("Could not connect to {$hostname} on port 443.");
        }
        $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);
        $parsed = $certificate ? openssl_x509_parse($certificate) : false;
        if (! $parsed) {
            throw new RuntimeException("{$hostname} sent no certificate that could be read.");
        }

        $names = collect(explode(',', $parsed['extensions']['subjectAltName'] ?? ''))
            ->map(fn ($n) => trim(str_replace('DNS:', '', $n)))->filter()->values()->all();

        return [
            'expires' => Carbon::createFromTimestamp($parsed['validTo_time_t'])->startOfDay(),
            'issuer' => $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? 'an unknown issuer',
            'names' => $names ?: array_values(array_filter([$parsed['subject']['CN'] ?? null])),
        ];
    }
}
