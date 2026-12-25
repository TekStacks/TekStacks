<?php

namespace App\Support\Dns;

use Illuminate\Support\Facades\Log;

/**
 * A caching resolver can hold a "no such record" answer for a while, which only delays verification; the job retries.
 * A lookup the resolver could not answer is logged as a warning; an answer with no records, the usual state before a
 * company adds one, as info.
 */
class SystemDnsLookup implements DnsLookup
{
    public function txt(string $name): array
    {
        return array_values(array_filter(array_map(
            fn (array $record) => $record['txt'] ?? implode('', $record['entries'] ?? []),
            $this->lookup($name, DNS_TXT, 'TXT'),
        )));
    }

    public function cname(string $name): array
    {
        return array_values(array_map(
            fn (array $record) => rtrim(strtolower($record['target'] ?? ''), '.'),
            $this->lookup($name, DNS_CNAME, 'CNAME'),
        ));
    }

    /**
     * The resolver's answer, or false when it gave none.
     *
     * @return list<array<string, mixed>>|false
     */
    protected function records(string $name, int $type): array|false
    {
        return @dns_get_record($name, $type);
    }

    /** @return list<array<string, mixed>> */
    private function lookup(string $name, int $type, string $label): array
    {
        $records = $this->records($name, $type);
        if ($records === false) {
            Log::warning('DNS lookup failed', ['name' => $name, 'type' => $label, 'error' => error_get_last()['message'] ?? 'no answer']);

            return [];
        }
        if ($records === []) {
            Log::info('DNS lookup found no record', ['name' => $name, 'type' => $label]);
        }

        return $records;
    }
}
