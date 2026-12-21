<?php

namespace App\Support\Dns;

/**
 * A caching resolver can hold a "no such record" answer for a while, which only delays verification; the job retries.
 */
class SystemDnsLookup implements DnsLookup
{
    public function txt(string $name): array
    {
        return array_values(array_filter(array_map(
            fn (array $record) => $record['txt'] ?? implode('', $record['entries'] ?? []),
            @dns_get_record($name, DNS_TXT) ?: [],
        )));
    }

    public function cname(string $name): array
    {
        return array_values(array_map(
            fn (array $record) => rtrim(strtolower($record['target'] ?? ''), '.'),
            @dns_get_record($name, DNS_CNAME) ?: [],
        ));
    }
}
