<?php

namespace App\Services\Checks\Registry;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * RDAP requests to the registry that holds a domain, an IP address or an AS number, found through IANA's bootstrap
 * files, and to the RDAP servers a registry's record links to.
 *
 * Every host is resolved and checked before it is asked, and the request connects to the address that was checked and
 * follows no redirect, so a record cannot steer a lookup onto a private address.
 */
class RdapClient
{
    private const BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    private const CACHE_KEY = 'services.rdap.bootstrap';

    /** IANA's lists of address blocks and their RDAP servers, by IP version. */
    private const IP_BOOTSTRAP_URLS = [4 => 'https://data.iana.org/rdap/ipv4.json', 6 => 'https://data.iana.org/rdap/ipv6.json'];

    /** IANA's list of AS number ranges and their RDAP servers. */
    private const ASN_BOOTSTRAP_URL = 'https://data.iana.org/rdap/asn.json';

    private const TIMEOUT = 15;

    public function __construct(private readonly PublicHttp $http) {}

    /**
     * The RDAP base URL of the registry for an extension, such as com.
     *
     * @return string|null null when the extension's registry has no RDAP server
     *
     * @throws RefusedHost|ConnectionException|BootstrapUnavailable when IANA's list cannot be read
     */
    public function serverFor(string $extension): ?string
    {
        foreach ($this->bootstrap() as $service) {
            [$extensions, $urls] = (is_array($service) ? array_values($service) : []) + [[], []];
            if (is_array($extensions) && in_array($extension, $extensions, true)) {
                foreach (is_array($urls) ? $urls : [] as $url) {
                    if (is_string($url) && str_starts_with($url, 'https://')) {
                        return $url;
                    }
                }
            }
        }

        return null;
    }

    /**
     * The RDAP base URL of the registry that holds an IP address's block.
     *
     * @return string|null null when no registry is listed for the address
     *
     * @throws RefusedHost|ConnectionException|BootstrapUnavailable when IANA's list cannot be read
     */
    public function ipServerFor(string $ip): ?string
    {
        $version = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 4 : 6;
        foreach ($this->bootstrap(self::IP_BOOTSTRAP_URLS[$version], self::CACHE_KEY.'.ipv'.$version) as $service) {
            [$blocks, $urls] = (is_array($service) ? array_values($service) : []) + [[], []];
            $blocks = is_array($blocks) ? array_filter($blocks, 'is_string') : [];
            if ($blocks !== [] && IpUtils::checkIp($ip, $blocks)) {
                foreach (is_array($urls) ? $urls : [] as $url) {
                    if (is_string($url) && str_starts_with($url, 'https://')) {
                        return $url;
                    }
                }
            }
        }

        return null;
    }

    /**
     * The RDAP base URL of the registry that holds an AS number.
     *
     * @return string|null null when no registry is listed for the AS
     *
     * @throws RefusedHost|ConnectionException|BootstrapUnavailable when IANA's list cannot be read
     */
    public function asnServerFor(int $asn): ?string
    {
        foreach ($this->bootstrap(self::ASN_BOOTSTRAP_URL, self::CACHE_KEY.'.asn') as $service) {
            [$ranges, $urls] = (is_array($service) ? array_values($service) : []) + [[], []];
            foreach (is_array($ranges) ? array_filter($ranges, 'is_string') : [] as $range) {
                [$from, $to] = array_map('intval', explode('-', $range, 2)) + [1 => (int) $range];
                if ($asn >= $from && $asn <= $to) {
                    foreach (is_array($urls) ? $urls : [] as $url) {
                        if (is_string($url) && str_starts_with($url, 'https://')) {
                            return $url;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Asks an RDAP server over HTTPS.
     *
     * @throws RefusedHost when the URL is not plain HTTPS or its host is not one a lookup may connect to
     * @throws ConnectionException when the server cannot be reached
     */
    public function get(string $url): Response
    {
        return $this->http->get($url, accept: 'application/rdap+json', timeout: self::TIMEOUT);
    }

    /**
     * One of IANA's bootstrap lists of extensions, address blocks or AS numbers and their RDAP servers, kept a day once
     * it loads. A failed fetch is not kept, so one failure does not blind every lookup until the next day.
     *
     * @return array<int, mixed>
     *
     * @throws RefusedHost|ConnectionException|BootstrapUnavailable
     */
    private function bootstrap(string $url = self::BOOTSTRAP_URL, string $key = self::CACHE_KEY): array
    {
        $services = Cache::get($key);
        if (is_array($services) && $services !== []) {
            return $services;
        }

        $response = $this->get($url);
        $services = $response->json('services');
        if (! $response->successful() || ! is_array($services) || $services === []) {
            throw new BootstrapUnavailable($response);
        }
        Cache::put($key, $services, now()->addDay());

        return $services;
    }
}
