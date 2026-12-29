<?php

namespace App\Support\Dns;

use App\Tenancy\SingleTenantResolver;
use App\Tenancy\TenantResolver;
use Illuminate\Support\Str;

/**
 * Turns a survey into verdicts, with no network of its own.
 *
 * Every check is ['status' => pass|warn|fail|info, 'title', 'detail', 'values'].
 */
class DnsChecks
{
    /**
     * SOA timer ranges recommended for most zones, in seconds: minimum, maximum and label.
     *
     * @var array<string, array{0: int, 1: int, 2: string}>
     */
    private const SOA_RANGES = [
        'refresh' => [1200, 43200, 'Refresh'],
        'retry' => [120, 7200, 'Retry'],
        'expire' => [604800, 1209600, 'Expire'],
        'minimum' => [300, 86400, 'Minimum TTL'],
    ];

    /** One SPF mechanism with its optional qualifier, as RFC 7208 spells them. */
    private const SPF_MECHANISM = '#^[+\-~?]?(all|include:\S+|exists:\S+|ip4:[0-9./]+|ip6:[0-9a-f:./]+|(a|mx)(:[^\s/]+)?(/\d+)?(//\d+)?|ptr(:\S+)?)$#i';

    /** One SPF modifier, such as redirect= or exp=. */
    private const SPF_MODIFIER = '#^[a-z][a-z0-9_.\-]*=\S*$#i';

    /**
     * @param  array<string, mixed>  $facts
     * @return array<int, array{key: string, title: string, checks: array<int, array<string, mixed>>}>
     */
    public function sections(array $facts): array
    {
        $unanswered = ['key' => 'unanswered', 'title' => 'Not answered', 'checks' => $this->unansweredChecks($facts['unanswered'])];

        if (! $facts['parent']['delegated']) {
            return array_values(array_filter([$unanswered, ['key' => 'parent', 'title' => 'Parent', 'checks' => [$this->notDelegated($facts)]]], fn (array $section) => $section['checks'] !== []));
        }

        return array_values(array_filter([
            $unanswered,
            ['key' => 'parent', 'title' => 'Parent', 'checks' => $this->parentChecks($facts)],
            ['key' => 'soa', 'title' => 'SOA', 'checks' => $this->soaChecks($facts)],
            ['key' => 'mx', 'title' => 'Mail (MX)', 'checks' => $this->mxChecks($facts)],
            ['key' => 'mail_auth', 'title' => 'Mail authentication', 'checks' => $this->mailAuthChecks($facts['nameservers'])],
            ['key' => 'web', 'title' => 'Web', 'checks' => $this->webChecks($facts)],
            ['key' => 'dnssec', 'title' => 'DNSSEC', 'checks' => $this->dnssecChecks($facts)],
        ], fn (array $section) => $section['checks'] !== []));
    }

    /**
     * @param  array<int, array{checks: array<int, array<string, mixed>>}>  $sections
     * @return array{pass: int, warn: int, fail: int}
     */
    public function tally(array $sections): array
    {
        $tally = ['pass' => 0, 'warn' => 0, 'fail' => 0];

        foreach ($sections as $section) {
            foreach ($section['checks'] as $check) {
                if (isset($tally[$check['status']])) {
                    $tally[$check['status']]++;
                }
            }
        }

        return $tally;
    }

    /**
     * The questions that got no answer and that no other check names, with where they were asked.
     *
     * @param  list<array{question: string, server: string, error: string, named: bool}>  $unanswered
     * @return list<array<string, mixed>>
     */
    private function unansweredChecks(array $unanswered): array
    {
        $rows = array_map(fn (array $miss) => "{$miss['question']} at {$miss['server']}: {$miss['error']}", array_values(array_filter($unanswered, fn (array $miss) => ! $miss['named'])));

        return $rows === [] ? [] : [$this->check('warn', 'Questions not answered', 'These questions got no answer. A check that needs one took it from another nameserver that answered, or says it could not be checked.', $rows)];
    }

    /**
     * Why the domain has no delegation to report on: the resolvers, the ending, the parent's servers, or the name itself.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function notDelegated(array $facts): array
    {
        $parent = $facts['parent'];

        if (! $parent['resolvers_answered']) {
            return $this->check('fail', 'Parent servers found', $this->noAnswer('The public resolvers ('.implode(', ', DnsSurvey::RESOLVERS).") did not answer, so the .{$parent['zone']} servers could not be found."));
        }

        if (! $parent['zone_exists']) {
            return $this->check('fail', 'Domain ending', "There is no .{$parent['zone']} domain ending. Check the spelling.");
        }

        if (! $parent['answered']) {
            return $this->check('fail', 'Parent servers answer', $this->noAnswer("None of the .{$parent['zone']} servers answered, so the delegation could not be checked."));
        }

        if ($parent['rcode'] === 'NOERROR' && str_contains($parent['zone'], '.')) {
            return $this->check('info', 'Domain is delegated', "{$facts['domain']} is a name inside {$parent['zone']}, not delegated on its own. Run the report for {$parent['zone']}.");
        }

        return $this->check('fail', 'Domain is delegated', "The .{$parent['zone']} servers have no nameservers for {$facts['domain']}. It is not registered, or the registration has lapsed or been suspended.");
    }

    /** A self-hosted install is told to look at its own firewall; anyone else is told what failed and to try again. */
    private function noAnswer(string $what): string
    {
        return app(TenantResolver::class) instanceof SingleTenantResolver
            ? "It looks like a firewall is blocking DNS queries from your TekStacks server to the internet. The DNS report needs outbound UDP and TCP port 53; going through your own DNS servers isn't enough."
            : "{$what} Try again later.";
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function parentChecks(array $facts): array
    {
        $parent = $facts['parent'];
        $nameservers = $facts['nameservers'];
        $checks = [];

        $checks[] = $this->check('pass', 'Nameservers at the parent', "The .{$parent['zone']} servers delegate this domain to ".count($parent['ns']).' '.Str::plural('nameserver', count($parent['ns'])).'.', array_map(
            fn (string $host) => $host.match (true) {
                isset($nameservers[$host]['ip']) => "  [{$nameservers[$host]['ip']}]",
                in_array($host, $facts['not_asked'], true) => '  [not asked]',
                $nameservers[$host]['ip_unanswered'] ?? false => '  [address not answered]',
                default => '  [no address]',
            },
            $parent['ns'],
        ));

        $inZone = array_values(array_filter($parent['ns'], fn (string $host) => str_ends_with($host, '.'.$facts['domain'])));

        if ($inZone === []) {
            $checks[] = $this->check('pass', 'Glue records', 'Not needed: the nameservers are outside this domain.');
        } else {
            $missing = array_values(array_filter($inZone, fn (string $host) => empty($parent['glue'][$host]['A'])));
            $checks[] = $missing === []
                ? $this->check('pass', 'Glue records', 'The parent gives addresses for the nameservers inside this domain.', array_map(fn (string $host) => $host.'  '.implode(', ', [...$parent['glue'][$host]['A'], ...$parent['glue'][$host]['AAAA'] ?? []]), $inZone))
                : $this->check('fail', 'Glue records', 'These nameservers are inside the domain but the parent gives no address for them, so they cannot be reached.', $missing);
        }

        $glueCheck = $this->glueMatchCheck($parent['glue'], $facts['zone_glue']);

        if ($glueCheck !== null) {
            $checks[] = $glueCheck;
        }

        $zoneNs = $facts['zone_ns'];
        $checks[] = $zoneNs === []
            ? $this->check('fail', 'Parent and zone agree', 'No nameserver returned NS records for the zone.')
            : ($zoneNs === $parent['ns']
                ? $this->check('pass', 'Parent and zone agree', 'The nameservers the zone lists match the delegation.')
                : $this->check('warn', 'Parent and zone agree', 'The zone lists different nameservers from the parent. Resolvers follow the parent; the difference should be fixed at the registrar or in the zone.', [
                    'Parent:  '.implode(', ', $parent['ns']),
                    'Zone:    '.implode(', ', $zoneNs),
                ]));

        $unreachable = [];
        $lame = [];
        $refused = [];

        foreach ($nameservers as $host => $nameserver) {
            if ($nameserver['refused']) {
                $refused[] = "{$host}  [{$nameserver['ip']}]  ".NetDns2Probe::REFUSED;

                continue;
            }

            $soa = $nameserver['answers']['soa'] ?? null;

            if ($soa === null || $soa['rcode'] === null) {
                $unreachable[] = $host.match (true) {
                    $nameserver['ip'] !== null => "  [{$nameserver['ip']}]  ".($soa['error'] ?? 'no answer'),
                    $nameserver['ip_unanswered'] => '  (the public resolvers did not answer for its address)',
                    default => '  (no address)',
                };
            } elseif (! DnsSurvey::serves($nameserver)) {
                $lame[] = "{$host}  [{$nameserver['ip']}]  answered {$soa['rcode']}".($soa['authoritative'] ? '' : ', not authoritative');
            }
        }

        if ($refused !== []) {
            $checks[] = $this->check('fail', 'Public addresses', 'These nameservers point at a private or reserved address that nothing on the internet can reach. This report does not contact them.', $refused);
        }

        if ($unreachable !== []) {
            $checks[] = $this->check('fail', 'Every nameserver answers', count($unreachable).' of '.count($nameservers).' nameservers did not answer.', $unreachable);
        }

        if ($lame !== []) {
            $checks[] = $this->check('fail', 'No lame delegation', 'These nameservers answered but are not serving the zone.', $lame);
        }

        if ($unreachable === [] && $lame === [] && $refused === []) {
            $checks[] = $this->check('pass', 'Every nameserver answers', 'Every nameserver answered authoritatively.');
        }

        if ($facts['not_asked'] !== []) {
            $checks[] = $this->check('info', 'Nameservers not asked', 'This report asks at most '.DnsSurvey::MAX_NAMESERVERS.' nameservers, so these were left out.', $facts['not_asked']);
        }

        $count = count($parent['ns']);
        $checks[] = $count >= 2
            ? $this->check('pass', 'At least two nameservers', "{$count} nameservers.")
            : $this->check('fail', 'At least two nameservers', 'Only one nameserver. If it goes down, the domain stops resolving.');

        $networks = array_values(array_unique(array_filter(array_map(
            fn (array $nameserver) => $nameserver['ip'] === null ? null : implode('.', array_slice(explode('.', $nameserver['ip']), 0, 3)).'.0/24',
            $nameservers,
        ))));

        if (count($networks) > 1) {
            $checks[] = $this->check('pass', 'Network diversity', 'Nameservers are on '.count($networks).' different /24 networks.');
        } elseif ($networks !== []) {
            $checks[] = $this->check('warn', 'Network diversity', 'Every nameserver is on one /24 network, so one network outage takes them all down.', $networks);
        }

        $tested = array_filter($nameservers, fn (array $nameserver) => $nameserver['open_recursion'] !== null);
        $open = array_keys(array_filter($tested, fn (array $nameserver) => $nameserver['open_recursion']));
        if ($tested !== []) {
            $checks[] = $open === []
                ? $this->check('pass', 'No open recursion', count($tested) === count($nameservers) ? 'No nameserver resolves outside names for strangers.' : 'No nameserver that was tested resolves outside names for strangers.')
                : $this->check('fail', 'No open recursion', 'These nameservers resolve any name for anyone, which gets them used in DDoS amplification attacks.', $open);
        }

        return $checks;
    }

    /**
     * Compares the IPv4 glue the parent gives with the addresses the zone itself gives.
     *
     * @param  array<string, array<string, array<int, string>>>  $glue
     * @param  array<string, array<int, string>>  $zoneGlue
     * @return array<string, mixed>|null null when there is no glue the zone was asked about
     */
    private function glueMatchCheck(array $glue, array $zoneGlue): ?array
    {
        $rows = [];
        $matches = true;

        foreach ($zoneGlue as $host => $zone) {
            $parent = $glue[$host]['A'] ?? [];
            sort($parent);
            sort($zone);
            $matches = $matches && $parent === $zone;
            $rows[] = "{$host}  glue ".(implode(', ', $parent) ?: 'none').', zone '.(implode(', ', $zone) ?: 'none');
        }

        if ($rows === []) {
            return null;
        }

        return $matches
            ? $this->check('pass', 'Glue matches the zone', 'The addresses the parent gives match the ones the zone gives.', $rows)
            : $this->check('warn', 'Glue matches the zone', 'The parent gives different addresses from the zone for a nameserver, so some resolvers reach the wrong server. Update the glue at the registrar.', $rows);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function soaChecks(array $facts): array
    {
        $soas = [];

        foreach (array_filter($facts['nameservers'], [DnsSurvey::class, 'serves']) as $host => $nameserver) {
            $record = $this->recordsIn($nameserver['answers']['soa'], 'SOA')[0] ?? null;

            if ($record !== null) {
                $soas[$host] = $record['data'];
            }
        }

        if ($soas === []) {
            return [$this->check('fail', 'SOA record', 'No nameserver returned an SOA record.')];
        }

        $checks = [];
        $serials = array_unique(array_column($soas, 'serial'));

        $checks[] = count($serials) === 1
            ? $this->check('pass', 'Serial matches', 'Every nameserver reports serial '.reset($serials).'.')
            : $this->check('warn', 'Serial matches', 'The nameservers report different serials, so they are serving different copies of the zone.', array_map(
                fn (string $host) => "{$host}  {$soas[$host]['serial']}",
                array_keys($soas),
            ));

        $soa = reset($soas);
        $nsHosts = array_values(array_unique([...$facts['parent']['ns'], ...$facts['zone_ns']]));

        $checks[] = in_array($soa['mname'], $nsHosts, true)
            ? $this->check('pass', 'Primary nameserver', "{$soa['mname']}, one of the domain's nameservers.")
            : $this->check('info', 'Primary nameserver', "{$soa['mname']} is not one of the listed nameservers. Normal for a hidden primary.");

        foreach (self::SOA_RANGES as $field => [$min, $max, $label]) {
            $value = $soa[$field];
            $inRange = $value >= $min && $value <= $max;

            if ($field === 'retry' && $value >= $soa['refresh']) {
                $checks[] = $this->check('warn', $label, "Retry is {$value} seconds, not less than refresh ({$soa['refresh']}).");

                continue;
            }

            $checks[] = $inRange
                ? $this->check('pass', $label, "{$value} seconds.")
                : $this->check('warn', $label, "{$value} seconds. {$min} to {$max} is recommended.");
        }

        return $checks;
    }

    /**
     * The mail servers: present, named rather than a CNAME or IP address, resolvable, with reverse DNS.
     *
     * @param  array<string, mixed>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function mxChecks(array $facts): array
    {
        $mail = $facts['mail'];

        if ($this->firstAnswering($facts['nameservers']) === null) {
            return [];
        }

        if (! $facts['mx_answered']) {
            return [$this->unchecked('MX records', 'MX')];
        }

        if ($mail === []) {
            return [$this->check('warn', 'MX records', 'No MX records, so this domain cannot receive email.')];
        }

        if (count($mail) === 1 && $mail[0]['host'] === '') {
            return [$this->check('info', 'MX records', 'A null MX record: the domain says it accepts no email.')];
        }

        $total = count($mail) + count($facts['mail_not_looked_up']);
        $checks = [$this->check('pass', 'MX records', $total.' '.Str::plural('mail server', $total).'.', array_map(
            fn (array $host) => "{$host['preference']}  {$host['host']}".($host['ips'] === [] ? '' : '  ['.implode(', ', $host['ips']).']'),
            $mail,
        ))];

        if ($facts['mail_not_looked_up'] !== []) {
            $checks[] = $this->check('info', 'Mail servers not looked up', 'This report looks up at most '.DnsSurvey::MAX_MAIL_HOSTS.' mail servers, so these were left out.', $facts['mail_not_looked_up']);
        }

        $bad = array_values(array_filter($mail, fn (array $host) => $host['is_ip'] || $host['is_cname']));
        $checks[] = $bad === []
            ? $this->check('pass', 'Not a CNAME or IP', 'Every MX host is a name with its own address.')
            : $this->check('fail', 'Not a CNAME or IP', 'MX records must name a host with its own A record, not an IP address or a CNAME. Some senders will refuse to deliver.', array_map(
                fn (array $host) => $host['host'].($host['is_ip'] ? '  is an IP address' : '  is a CNAME'),
                $bad,
            ));

        $notLookedUp = array_values(array_filter($mail, fn (array $host) => $host['unanswered']));
        if ($notLookedUp !== []) {
            $checks[] = $this->check('warn', 'Mail servers looked up', 'These mail servers could not be looked up: the public resolvers did not answer.', array_map(
                fn (array $host) => "{$host['preference']}  {$host['host']}",
                $notLookedUp,
            ));
        }

        $unresolved = array_values(array_filter($mail, fn (array $host) => ! $host['is_ip'] && ! $host['unanswered'] && $host['ips'] === []));

        if ($unresolved !== []) {
            $checks[] = $this->check('fail', 'Mail servers resolve', 'These mail servers have no address, so mail to them cannot be delivered.', array_map(
                fn (array $host) => "{$host['preference']}  {$host['host']}",
                $unresolved,
            ));
        }

        $ptrRows = [];
        $missing = false;
        $unasked = false;

        foreach ($mail as $host) {
            foreach ($host['ptr'] as $ip => $ptr) {
                $ptrRows[] = "{$ip}  ->  ".match ($ptr) {
                    null => '(none)',
                    false => '(no answer)',
                    default => $ptr,
                };
                $missing = $missing || $ptr === null;
                $unasked = $unasked || $ptr === false;
            }
        }

        if ($ptrRows !== []) {
            $checks[] = match (true) {
                $missing => $this->check('warn', 'Reverse DNS', 'A mail server address has no reverse DNS (PTR) record. Many receiving servers reject or spam folder mail from such an address.', $ptrRows),
                $unasked => $this->check('warn', 'Reverse DNS', 'Reverse DNS could not be checked for every address: the public resolvers did not answer.', $ptrRows),
                default => $this->check('pass', 'Reverse DNS', 'Every mail server address has reverse DNS.', $ptrRows),
            };
        }

        return $checks;
    }

    /**
     * One SPF record that parses, and a DMARC record with an enforcing policy.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @return array<int, array<string, mixed>>
     */
    private function mailAuthChecks(array $nameservers): array
    {
        if ($this->firstAnswering($nameservers) === null) {
            return [];
        }

        $txtAnswer = $this->answerOf($nameservers, 'txt');
        $dmarcAnswer = $this->answerOf($nameservers, 'dmarc');
        $txt = array_map(fn (array $record) => $record['data']['text'], $this->recordsIn($txtAnswer, 'TXT'));
        $spf = array_values(array_filter($txt, fn (string $text) => preg_match('/^v=spf1(\s|$)/i', $text) === 1));
        $dmarc = array_values(array_filter(
            array_map(fn (array $record) => $record['data']['text'], $this->recordsIn($dmarcAnswer, 'TXT')),
            fn (string $text) => str_starts_with(strtolower($text), 'v=dmarc1'),
        ));

        $checks = [];
        $invalid = $spf === [] ? [] : $this->invalidSpfTerms($spf[0]);

        if ($txtAnswer === null) {
            $checks[] = $this->unchecked('SPF', 'TXT');
        } elseif ($spf === []) {
            $checks[] = $this->check('warn', 'SPF', 'No SPF record, so nothing tells receiving servers which servers may send mail for this domain.');
        } elseif (count($spf) > 1) {
            $checks[] = $this->check('fail', 'SPF', 'More than one SPF record. Receivers treat that as an error and SPF fails.', $spf);
        } elseif ($invalid !== []) {
            $checks[] = $this->check('fail', 'SPF', 'The SPF record does not parse, so receivers treat it as an error. Not valid: '.implode(', ', $invalid).'.', $spf);
        } elseif (preg_match('/(^|\s)\+?all(\s|$)/i', $spf[0])) {
            $checks[] = $this->check('fail', 'SPF', 'The record ends in +all, which lets any server on the internet send as this domain.', $spf);
        } else {
            $checks[] = $this->check('pass', 'SPF', 'One SPF record.', $spf);
        }

        if ($dmarcAnswer === null) {
            $checks[] = $this->unchecked('DMARC', 'TXT');
        } elseif ($dmarc === []) {
            $checks[] = $this->check('warn', 'DMARC', 'No DMARC record. Gmail and Yahoo expect one from bulk senders.');
        } elseif (preg_match('/(^|;)\s*p\s*=\s*none/i', $dmarc[0])) {
            $checks[] = $this->check('warn', 'DMARC', 'Policy is none, so mail that fails SPF and DKIM is still delivered.', $dmarc);
        } else {
            $checks[] = $this->check('pass', 'DMARC', 'Published with an enforcing policy.', $dmarc);
        }

        return $checks;
    }

    /**
     * The apex and www records, flagging a CNAME at the apex.
     *
     * @param  array<string, mixed>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function webChecks(array $facts): array
    {
        $nameservers = $facts['nameservers'];

        if ($this->firstAnswering($nameservers) === null) {
            return [];
        }

        $domain = $facts['domain'];
        $cnameAnswer = $this->answerOf($nameservers, 'cname');
        $apexCname = $this->recordsIn($cnameAnswer, 'CNAME');

        $checks = [$cnameAnswer === null ? $this->unchecked('No CNAME at the apex', 'CNAME') : ($apexCname === []
            ? $this->check('pass', 'No CNAME at the apex', 'The bare domain is not a CNAME.')
            : $this->check('fail', 'No CNAME at the apex', 'The bare domain is a CNAME. That breaks its MX, NS and other records and is not allowed.', array_column($apexCname, 'value')))];

        $aAnswer = $this->answerOf($nameservers, 'a');
        $apex = array_map(fn (array $record) => "{$record['type']}  {$record['data']['address']}", [
            ...$this->recordsIn($aAnswer, 'A'),
            ...$this->recordsIn($this->answerOf($nameservers, 'aaaa'), 'AAAA'),
        ]);

        $checks[] = $aAnswer === null && $apex === [] ? $this->unchecked($domain, 'A') : ($apex === []
            ? $this->check('warn', $domain, 'The bare domain has no address, so it does not load in a browser.')
            : $this->check('pass', $domain, 'Resolves.', $apex));

        $wwwAnswer = $this->answerOf($nameservers, 'www');
        $www = [];

        foreach ([...($wwwAnswer['answer'] ?? []), ...$this->recordsIn($this->answerOf($nameservers, 'www_aaaa'), 'AAAA')] as $record) {
            $row = match ($record['type']) {
                'CNAME' => "CNAME  {$record['data']['target']}",
                'A', 'AAAA' => "{$record['type']}  {$record['data']['address']}",
                default => null,
            };

            if ($row !== null) {
                $www[$row] = $row;
            }
        }

        $checks[] = $wwwAnswer === null && $www === [] ? $this->unchecked("www.{$domain}", 'A') : ($www === []
            ? $this->check('warn', "www.{$domain}", 'Has no record, so www does not load.')
            : $this->check('pass', "www.{$domain}", 'Resolves.', array_values($www)));

        return $checks;
    }

    /**
     * Compares the parent's DS records with the zone's DNSKEY records by key tag and algorithm. The
     * signatures and the chain of trust are not validated.
     *
     * @param  array<string, mixed>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function dnssecChecks(array $facts): array
    {
        $ds = $facts['parent']['ds'];
        $dnskey = $this->answerOf($facts['nameservers'], 'dnskey');
        $keys = array_map(fn (array $record) => $record['data'], $this->recordsIn($dnskey, 'DNSKEY'));

        if (! $facts['parent']['ds_answered']) {
            return [$this->check('warn', 'DNSSEC', 'DNSSEC could not be checked: the parent did not answer the DS question.')];
        }

        if ($dnskey === null) {
            return $this->firstAnswering($facts['nameservers']) === null ? [] : [$this->unchecked('DNSSEC', 'DNSKEY')];
        }

        if ($ds === [] && $keys === []) {
            return [$this->check('info', 'DNSSEC', 'Off. The parent has no DS record and the zone publishes no DNSKEY.')];
        }

        $list = fn (array $records) => implode(', ', array_map(fn (array $record) => "{$record['key_tag']} (algorithm {$record['algorithm']})", $records));

        if ($keys === []) {
            return [$this->check('fail', 'DNSSEC', 'The parent has DS records but the zone publishes no DNSKEY. Validating resolvers will refuse to resolve this domain.', ['DS at parent:  '.$list($ds)])];
        }

        if ($ds === []) {
            return [$this->check('warn', 'DNSSEC', 'Off: the zone is signed but the parent has no DS record, so the signatures are never checked. Add the DS record at the registrar.', ['DNSKEY:        '.$list($keys)])];
        }

        $matched = array_filter($ds, fn (array $record) => array_filter(
            $keys,
            fn (array $key) => $key['key_tag'] === $record['key_tag'] && $key['algorithm'] === $record['algorithm'],
        ) !== []);

        $values = ['DS at parent:  '.$list($ds), 'DNSKEY:        '.$list($keys)];

        return [$matched === []
            ? $this->check('fail', 'DNSSEC', 'No DS record at the parent matches a key in the zone. Validating resolvers will refuse to resolve this domain.', $values)
            : $this->check('pass', 'DNSSEC', 'Signed, and a DS record at the parent matches a key in the zone.', $values)];
    }

    /**
     * The terms of an SPF record that are neither a mechanism nor a modifier.
     *
     * @return array<int, string>
     */
    private function invalidSpfTerms(string $record): array
    {
        $terms = preg_split('/\s+/', trim($record)) ?: [];

        return array_values(array_filter(
            array_slice($terms, 1),
            fn (string $term) => preg_match(self::SPF_MECHANISM, $term) !== 1 && preg_match(self::SPF_MODIFIER, $term) !== 1,
        ));
    }

    /**
     * The first nameserver that serves the zone.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @return array<string, mixed>|null
     */
    private function firstAnswering(array $nameservers): ?array
    {
        foreach ($nameservers as $nameserver) {
            if (DnsSurvey::serves($nameserver)) {
                return $nameserver;
            }
        }

        return null;
    }

    /**
     * One question's answer from the first nameserver that serves the zone and answered this question.
     *
     * @param  array<string, array<string, mixed>>  $nameservers
     * @return array<string, mixed>|null null when no such nameserver answered it
     */
    private function answerOf(array $nameservers, string $key): ?array
    {
        foreach ($nameservers as $nameserver) {
            if (DnsSurvey::serves($nameserver) && ($nameserver['answers'][$key]['rcode'] ?? null) !== null) {
                return $nameserver['answers'][$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $answer
     * @return list<array<string, mixed>>
     */
    private function recordsIn(?array $answer, string $type): array
    {
        return array_values(array_filter($answer['answer'] ?? [], fn (array $record) => $record['type'] === $type));
    }

    /** @return array<string, mixed> a warning that a check could not be made because no nameserver answered its question */
    private function unchecked(string $title, string $type): array
    {
        return $this->check('warn', $title, "{$title} could not be checked: no nameserver answered the {$type} question.");
    }

    /**
     * @param  array<int, string>  $values
     * @return array{status: string, title: string, detail: string, values: array<int, string>}
     */
    private function check(string $status, string $title, string $detail, array $values = []): array
    {
        return ['status' => $status, 'title' => $title, 'detail' => $detail, 'values' => array_values($values)];
    }
}
