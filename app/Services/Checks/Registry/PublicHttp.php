<?php

namespace App\Services\Checks\Registry;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTPS requests a lookup makes to a host a registry, a list or a public data service names. The host is resolved and
 * checked first, the request connects to the address that was checked and no redirect is followed, so no answer can
 * steer a lookup onto a private address.
 */
class PublicHttp
{
    public function __construct(private readonly PublicHost $hosts) {}

    /**
     * Asks for a URL over HTTPS.
     *
     * @param  array<string, string|int>  $query
     * @param  array{0: string, 1: string}|null  $basicAuth  a user name and password to send, for a service that needs an account
     *
     * @throws RefusedHost when the URL is not plain HTTPS or its host is not one a lookup may connect to
     * @throws ConnectionException when the host cannot be reached
     */
    public function get(string $url, array $query = [], string $accept = 'application/json', int $timeout = 15, ?array $basicAuth = null): Response
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RefusedHost(is_array($parts) ? (string) ($parts['host'] ?? $url) : $url);
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $address = $this->hosts->address($host);
        $port = $parts['port'] ?? 443;

        $request = Http::timeout($timeout)->connectTimeout($timeout)->accept($accept)->withoutRedirecting()
            ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]]);

        return ($basicAuth === null ? $request : $request->withBasicAuth(...$basicAuth))->get($url, $query);
    }
}
