<?php

namespace App\Files;

use Illuminate\Support\Facades\Log;

/**
 * The addresses a host name points at, IPv4 and IPv6, to check before connecting to it. Its own class so a
 * test can answer without the network.
 */
class HostResolver
{
    /** @return list<string> */
    public function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = array_values(array_unique(array_filter(array_map(fn (array $r) => $r['ip'] ?? $r['ipv6'] ?? null, $records ?: []))));
        if ($addresses === []) {
            Log::warning('DNS lookup found no address', ['host' => $host, 'error' => $records === false ? (error_get_last()['message'] ?? 'no answer') : 'no such name']);
        }

        return $addresses;
    }
}
