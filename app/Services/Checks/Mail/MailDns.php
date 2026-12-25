<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;

/** The DNS records a mail check reads: a name's TXT records, a domain's MX records and a host's addresses. */
class MailDns
{
    /**
     * @return list<string> the text of every TXT record at $name; none when it has none
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function texts(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);
        if ($records === false) {
            throw new CheckFailed("DNS did not answer for {$name}.", error_get_last()['message'] ?? 'no answer');
        }

        return array_values(array_map(fn (array $record) => mb_scrub((string) ($record['txt'] ?? ''), 'UTF-8'), $records));
    }

    /**
     * @return list<array{preference: int, host: string}> the MX records at $domain; a null MX has an empty host
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function mx(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_MX);
        if ($records === false) {
            throw new CheckFailed("DNS did not answer for {$domain}'s mail servers.", error_get_last()['message'] ?? 'no answer');
        }

        return array_values(array_map(fn (array $record) => [
            'preference' => (int) ($record['pri'] ?? 0),
            'host' => strtolower(rtrim((string) ($record['target'] ?? ''), '.')),
        ], $records));
    }

    /**
     * @return list<string> the IPv4 and IPv6 addresses of $host; none when it has none
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function addresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records === false) {
            throw new CheckFailed("DNS did not answer for {$host}'s addresses.", error_get_last()['message'] ?? 'no answer');
        }

        return array_values(array_unique(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records))));
    }

    /**
     * The texts at $name that start with $tag, such as v=spf1, compared without regard to case.
     *
     * @return list<string>
     *
     * @throws CheckFailed when DNS gave no answer
     */
    public function tagged(string $name, string $tag): array
    {
        return array_values(array_filter($this->texts($name), fn (string $text) => preg_match('/^'.preg_quote($tag, '/').'(\s|;|$)/i', trim($text)) === 1));
    }
}
