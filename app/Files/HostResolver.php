<?php

namespace App\Files;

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

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_unique(array_filter(array_map(fn (array $r) => $r['ip'] ?? $r['ipv6'] ?? null, $records))));
    }
}
