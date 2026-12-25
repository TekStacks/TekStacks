<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;

/** The DNS records an IP lookup reads, asked of the server's own resolver: PTR names, TXT strings and IPv4 addresses. */
class IpDns
{
    private const TYPES = ['PTR' => DNS_PTR, 'TXT' => DNS_TXT, 'A' => DNS_A];

    /**
     * @return list<string> the host names the PTR records at $name point to, lowercase without the final dot
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function ptr(string $name): array
    {
        return $this->records('PTR', $name);
    }

    /**
     * @return list<string> the text of every TXT record at $name
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function txt(string $name): array
    {
        return $this->records('TXT', $name);
    }

    /**
     * @return list<string> the IPv4 addresses of the A records at $name
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function a(string $name): array
    {
        return $this->records('A', $name);
    }

    /**
     * Each record's value: a PTR's host, a TXT's text or an A's address. None when the name has none.
     *
     * @param  'PTR'|'TXT'|'A'  $type
     * @return list<string>
     *
     * @throws CheckFailed when DNS gave no answer
     */
    protected function records(string $type, string $name): array
    {
        $records = @dns_get_record($name, self::TYPES[$type]);
        if ($records === false) {
            throw new CheckFailed("DNS did not answer for {$name}.", error_get_last()['message'] ?? 'no answer');
        }

        return array_values(array_filter(array_map(fn (array $record) => match ($type) {
            'PTR' => strtolower(rtrim((string) ($record['target'] ?? ''), '.')),
            'TXT' => mb_scrub((string) ($record['txt'] ?? ''), 'UTF-8'),
            'A' => (string) ($record['ip'] ?? ''),
        }, $records), fn (string $value) => $value !== ''));
    }
}
