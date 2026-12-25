<?php

namespace App\Support\Dns;

use App\Support\PublicAddress;

/**
 * Gathers what the parent zone and each of a domain's nameservers say about it, without judging the answers.
 *
 * Public resolvers are used only to find the parent zone's servers, the addresses of nameservers the parent gives no
 * glue for, and the mail servers' addresses and reverse DNS. The domain's own records always come straight from its nameservers. No
 * server is asked unless its address is public, so a zone that points at a private address gets no query sent there.
 *
 * A question no server answered is kept in the facts' unanswered list with where it was asked, so the checks never
 * read a missing answer as an empty one.
 */
class DnsSurvey
{
    /**
     * Questions put to every nameserver, keyed by what they answer: a prefix on the domain and a type.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const QUESTIONS = [
        'soa' => ['', 'SOA'],
        'ns' => ['', 'NS'],
        'a' => ['', 'A'],
        'aaaa' => ['', 'AAAA'],
        'cname' => ['', 'CNAME'],
        'mx' => ['', 'MX'],
        'txt' => ['', 'TXT'],
        'caa' => ['', 'CAA'],
        'dnskey' => ['', 'DNSKEY'],
        'www' => ['www.', 'A'],
        'www_aaaa' => ['www.', 'AAAA'],
        'dmarc' => ['_dmarc.', 'TXT'],
    ];

    /** Public recursive resolvers, asked in turn until one answers. */
    public const RESOLVERS = ['1.1.1.1', '8.8.8.8'];

    /**
     * A name none of the domain's nameservers would host, asked with recursion on to see whether a server
     * resolves the internet for strangers.
     */
    private const OUTSIDE_NAME = 'www.google.com';

    private const MAX_PARENT_SERVERS = 3;

    /**
     * The most nameservers one report asks: the parent's first, then the zone's own, each in name order. A zone can
     * list any number, and each one asked costs a dozen questions.
     */
    public const MAX_NAMESERVERS = 13;

    /**
     * The most mail servers one report looks up, in preference order, and the most addresses of each it
     * asks reverse DNS for. A zone can list any number, and each costs lookups.
     */
    public const MAX_MAIL_HOSTS = 10;

    private const MAX_MAIL_ADDRESSES = 4;

    /** @var list<array{question: string, server: string, error: string, cause: string, named: bool}> */
    private array $unanswered = [];

    public function __construct(private readonly DnsProbe $probe) {}

    /**
     * Whether a nameserver serves the zone: it answered the SOA question NOERROR and authoritatively. Only such a
     * server's answers are read as the zone's records; a lame one may answer NOERROR with nothing.
     *
     * @param  array<string, mixed>  $nameserver
     */
    public static function serves(array $nameserver): bool
    {
        return ($nameserver['answers']['soa']['rcode'] ?? null) === 'NOERROR' && $nameserver['answers']['soa']['authoritative'];
    }

    /**
     * @return array<string, mixed>
     */
    public function survey(string $domain): array
    {
        $this->unanswered = [];
        $parent = $this->parent($domain, $this->parentZone($domain));

        $facts = [
            'domain' => $domain,
            'parent' => $parent,
            'nameservers' => [],
            'zone_ns' => [],
            'zone_glue' => [],
            'not_asked' => [],
            'mail' => [],
            'mail_not_looked_up' => [],
            'mx_answered' => false,
            'unanswered' => [],
        ];

        if (! $parent['delegated']) {
            return ['unanswered' => $this->unanswered] + $facts;
        }

        $asked = array_slice($parent['ns'], 0, self::MAX_NAMESERVERS);
        $facts['nameservers'] = $this->interrogateAll($domain, $asked, $parent['glue']);
        $facts['zone_ns'] = $this->zoneNameservers($facts['nameservers']);

        $extra = array_values(array_diff($facts['zone_ns'], $parent['ns']));
        $extraAsked = array_slice($extra, 0, self::MAX_NAMESERVERS - count($asked));

        if ($extraAsked !== []) {
            $facts['nameservers'] += $this->interrogateAll($domain, $extraAsked, []);
        }

        $facts['not_asked'] = [...array_slice($parent['ns'], count($asked)), ...array_slice($extra, count($extraAsked))];

        $facts['zone_glue'] = $this->zoneGlue($facts['nameservers'], array_values(array_intersect(array_keys($parent['glue']), $asked)));

        [$mx, $facts['mx_answered']] = $this->mxRecords($facts['nameservers']);
        [$facts['mail'], $facts['mail_not_looked_up']] = $this->mailHosts($mx);
        $facts['unanswered'] = $this->unanswered;

        return $facts;
    }

    /**
     * Everything one nameserver says about the domain.
     *
     * @return array<string, mixed>
     */
    private function interrogate(string $domain, string $host, ?string $ip, bool $ipUnanswered): array
    {
        $result = ['host' => $host, 'ip' => $ip, 'ip_unanswered' => $ipUnanswered, 'refused' => false, 'answers' => [], 'open_recursion' => null];

        if ($ip === null) {
            return $result;
        }

        if (! PublicAddress::isPublicIp($ip)) {
            $result['refused'] = true;

            return $result;
        }

        foreach (self::QUESTIONS as $key => [$prefix, $type]) {
            $answer = $this->ask($ip, $prefix.$domain, $type);
            $result['answers'][$key] = $answer->toArray();
            $this->note($answer, "{$type} {$prefix}{$domain}", "{$host} [{$ip}]", $key === 'soa');

            // A server that does not answer the first question will not answer the rest, and waiting out
            // each timeout would hold up the whole report.
            if ($key === 'soa' && ! $answer->responded()) {
                return $result;
            }
        }

        $outside = $this->ask($ip, self::OUTSIDE_NAME, 'A', true);
        $this->note($outside, 'A '.self::OUTSIDE_NAME, "{$host} [{$ip}]");
        $result['open_recursion'] = $outside->responded() ? $outside->isNoError() && $outside->recursionAvailable && $outside->answer !== [] : null;

        return $result;
    }

    /**
     * The zone one label up: for example.co.uk this is co.uk.
     */
    private function parentZone(string $domain): string
    {
        return implode('.', array_slice(explode('.', $domain), 1));
    }

    /**
     * Asks the parent zone's own servers for the delegation: the NS set, the glue that comes with it and the DS records.
     * Notes whether the public resolvers answered for the parent zone and whether it exists, and the parent's response
     * code, so a typo in the ending, a name inside another domain and an outage each read as what they are.
     *
     * @return array<string, mixed>
     */
    private function parent(string $domain, string $parentZone): array
    {
        $result = ['zone' => $parentZone, 'resolvers_answered' => false, 'zone_exists' => false, 'answered' => false, 'rcode' => null,
            'delegated' => false, 'ns' => [], 'glue' => [], 'ds' => [], 'ds_answered' => false];

        $zone = $this->askResolvers($parentZone, 'NS', named: true);
        if ($zone === null) {
            return $result;
        }
        $result['resolvers_answered'] = true;
        $servers = array_map(fn (array $record) => $record['data']['host'], $zone->records('NS'));
        $result['zone_exists'] = $zone->isNoError() && $servers !== [];
        sort($servers);

        $missed = null;
        foreach (array_slice($servers, 0, self::MAX_PARENT_SERVERS) as $server) {
            $ip = $this->askResolvers($server, 'A')?->records('A')[0]['data']['address'] ?? null;
            if ($ip === null) {
                continue;
            }

            $referral = $this->ask($ip, $domain, 'NS');
            if (! $referral->responded()) {
                $missed ??= $referral;

                continue;
            }

            $result['answered'] = true;
            $result['rcode'] = $referral->rcode;
            if (! $referral->isNoError()) {
                return $result;
            }

            $records = $referral->records('NS', 'authority') ?: $referral->records('NS');
            $result['ns'] = array_values(array_unique(array_map(fn (array $record) => $record['data']['host'], $records)));
            sort($result['ns']);
            $result['delegated'] = $result['ns'] !== [];

            foreach ([...$referral->records('A', 'additional'), ...$referral->records('AAAA', 'additional')] as $glue) {
                if (in_array($glue['name'], $result['ns'], true)) {
                    $result['glue'][$glue['name']][$glue['type']][] = $glue['data']['address'];
                }
            }

            if ($result['delegated']) {
                $ds = $this->ask($ip, $domain, 'DS');
                $this->note($ds, "DS {$domain}", "{$server} [{$ip}]");
                $result['ds_answered'] = $ds->responded();
                $result['ds'] = array_map(fn (array $record) => $record['data'], $ds->records('DS'));
            }

            return $result;
        }

        if ($result['zone_exists']) {
            $this->note($missed ?? DnsAnswer::unreachable('has no address'), "NS {$domain}", "the .{$parentZone} servers", true);
        }

        return $result;
    }

    /**
     * Asks each nameserver in turn, by the parent's glue address or else the one a public resolver gives.
     *
     * @param  array<int, string>  $hosts
     * @param  array<string, array<string, array<int, string>>>  $glue
     * @return array<string, array<string, mixed>>
     */
    private function interrogateAll(string $domain, array $hosts, array $glue): array
    {
        $results = [];

        foreach ($hosts as $host) {
            $ip = $glue[$host]['A'][0] ?? null;
            $lookup = $ip === null ? $this->askResolvers($host, 'A', named: true) : null;
            $ip ??= $lookup?->records('A')[0]['data']['address'] ?? null;

            $results[$host] = $this->interrogate($domain, $host, $ip, $ip === null && $lookup === null);
        }

        return $results;
    }

    /**
     * The nameservers the zone itself lists, from every nameserver that serves it.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @return array<int, string>
     */
    private function zoneNameservers(array $nameservers): array
    {
        $hosts = [];

        foreach (array_filter($nameservers, [self::class, 'serves']) as $nameserver) {
            foreach ($nameserver['answers']['ns']['answer'] ?? [] as $record) {
                if ($record['type'] === 'NS') {
                    $hosts[] = $record['data']['host'];
                }
            }
        }

        $hosts = array_values(array_unique($hosts));
        sort($hosts);

        return $hosts;
    }

    /**
     * The IPv4 addresses the zone itself gives for each nameserver the parent sent glue for, asked of the first
     * nameserver that serves the zone.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @param  array<int, string>  $hosts
     * @return array<string, array<int, string>>
     */
    private function zoneGlue(array $nameservers, array $hosts): array
    {
        $answering = null;

        foreach ($nameservers as $nameserver) {
            if (self::serves($nameserver)) {
                $answering = $nameserver['ip'];

                break;
            }
        }

        if ($answering === null) {
            return [];
        }

        $addresses = [];

        foreach ($hosts as $host) {
            $answer = $this->ask($answering, $host, 'A');
            $this->note($answer, "A {$host}", $answering);

            if ($answer->isNoError()) {
                $addresses[$host] = array_map(fn (array $record) => $record['data']['address'], $answer->records('A'));
            }
        }

        return $addresses;
    }

    /**
     * The MX records of the first nameserver that serves the zone and answered the MX question, sorted by preference.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @return array{0: array<int, array<string, mixed>>, 1: bool} the records, and whether such a nameserver answered
     */
    private function mxRecords(array $nameservers): array
    {
        foreach ($nameservers as $nameserver) {
            if (self::serves($nameserver) && $nameserver['answers']['mx']['rcode'] !== null) {
                $records = array_values(array_filter($nameserver['answers']['mx']['answer'], fn (array $record) => $record['type'] === 'MX'));
                usort($records, fn (array $a, array $b) => [$a['data']['preference'], $a['data']['host']] <=> [$b['data']['preference'], $b['data']['host']]);

                return [$records, true];
            }
        }

        return [[], false];
    }

    /**
     * Each mail server's addresses (IPv6 only when it has no IPv4), whether its name is a CNAME or an IP
     * address, and the reverse DNS of each IPv4 address, all asked of a public resolver.
     * The mail servers themselves are never contacted.
     *
     * @param  array<int, array<string, mixed>>  $records  MX records in preference order
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} the hosts looked up, and the names of those left out
     */
    private function mailHosts(array $records): array
    {
        $hosts = [];

        foreach (array_slice($records, 0, self::MAX_MAIL_HOSTS) as $record) {
            $host = $record['data']['host'];
            $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
            $answer = $isIp ? null : $this->askResolvers($host, 'A', named: true);
            $ips = $answer === null ? [] : array_map(fn (array $a) => $a['data']['address'], $answer->records('A'));
            $v4 = $ips;

            // A host with no IPv4 address may still receive mail over IPv6.
            if (! $isIp && $answer !== null && $ips === []) {
                $answer = $this->askResolvers($host, 'AAAA', named: true) ?? $answer;
                $ips = array_map(fn (array $a) => $a['data']['address'], $answer->records('AAAA'));
            }

            // Each address's PTR host, null when it has none, false when no resolver answered.
            $ptr = [];
            foreach (array_slice($v4, 0, self::MAX_MAIL_ADDRESSES) as $ip) {
                $reverse = $this->askResolvers($this->reverseName($ip), 'PTR', named: true);
                $ptr[$ip] = $reverse === null ? false : ($reverse->records('PTR')[0]['data']['host'] ?? null);
            }

            $hosts[] = [
                'preference' => $record['data']['preference'],
                'host' => $host,
                'is_ip' => $isIp,
                'is_cname' => $answer !== null && $answer->records('CNAME') !== [],
                'unanswered' => ! $isIp && $answer === null,
                'ips' => $ips,
                'ptr' => $ptr,
            ];
        }

        $left = array_map(fn (array $record) => $record['data']['host'], array_slice($records, self::MAX_MAIL_HOSTS));

        return [$hosts, $left];
    }

    /**
     * The in-addr.arpa name to ask for an IPv4 address's PTR record.
     */
    private function reverseName(string $ip): string
    {
        return implode('.', array_reverse(explode('.', $ip))).'.in-addr.arpa';
    }

    /**
     * The first answer a public resolver gives, or null when none answers, which is noted as unanswered.
     *
     * @param  bool  $named  whether a check names this source itself
     */
    private function askResolvers(string $name, string $type, bool $named = false): ?DnsAnswer
    {
        foreach (self::RESOLVERS as $resolver) {
            $answer = $this->ask($resolver, $name, $type, true);

            if ($answer->responded()) {
                return $answer;
            }
        }

        $this->note($answer, "{$type} {$name}", 'the public resolvers', $named);

        return null;
    }

    /**
     * Keeps a question that got no answer, with where it was asked, unless the server was refused.
     *
     * @param  bool  $named  whether a check names this source itself, so the list of other unanswered questions leaves it out
     */
    private function note(DnsAnswer $answer, string $question, string $server, bool $named = false): void
    {
        if (! $answer->responded() && $answer->error !== NetDns2Probe::REFUSED) {
            $this->unanswered[] = ['question' => $question, 'server' => $server, 'error' => (string) $answer->error,
                'cause' => (string) ($answer->cause ?? $answer->error), 'named' => $named];
        }
    }

    /**
     * Puts one question to one server, unless the server's address is private or reserved.
     */
    private function ask(string $server, string $name, string $type, bool $recurse = false): DnsAnswer
    {
        if (! PublicAddress::isPublicIp($server)) {
            return DnsAnswer::unreachable(NetDns2Probe::REFUSED);
        }

        return $this->probe->ask($server, $name, $type, $recurse);
    }
}
