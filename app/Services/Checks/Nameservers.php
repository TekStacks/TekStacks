<?php

namespace App\Services\Checks;

use Illuminate\Support\Facades\Log;

/** The nameservers DNS gives a domain. */
class Nameservers
{
    /** @return list<string> the NS targets at $domain as the resolver gives them; none when it gave no answer */
    public function of(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_NS);
        if ($records === false) {
            Log::warning('DNS lookup failed', ['name' => $domain, 'type' => 'NS', 'error' => error_get_last()['message'] ?? 'no answer']);

            return [];
        }

        return array_values(array_filter(array_map(fn (array $record) => is_string($record['target'] ?? null) ? $record['target'] : null, $records)));
    }
}
