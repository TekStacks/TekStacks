<?php

namespace App\Services\Checks\Ip;

use App\Files\HostResolver;
use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;
use App\Services\Checks\Registry\BootstrapUnavailable;
use App\Services\Checks\Registry\RdapClient;
use App\Services\Checks\Registry\RdapRecord;
use App\Services\Checks\Registry\RefusedHost;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * What public sources say about a public IP address: its reverse name, the network block its registry records, the
 * route that covers it as Team Cymru and RIPEstat see it, the announcing AS's owner and PeeringDB record, the blocklists
 * that list it, whether it is a Tor exit, what Shodan knows of its open ports and the cloud ranges it falls in, and,
 * with the company's own GeoLite2 account, its location. Each source is asked on its own, so one that fails is named
 * and logged and the others still show.
 */
class IpReport
{
    /** DNS blocklists that answer low volume queries from a server's own resolver, as zone to name. */
    public const BLOCKLISTS = ['bl.spamcop.net' => 'SpamCop', 'psbl.surriel.com' => 'PSBL', 'bl.mailspike.net' => 'Mailspike'];

    /** The most reverse names shown. */
    private const MAX_NAMES = 5;

    /** The registries behind the RDAP servers, by a label of the server's host. */
    private const REGISTRIES = ['afrinic' => 'AFRINIC', 'apnic' => 'APNIC', 'arin' => 'ARIN', 'lacnic' => 'LACNIC', 'ripe' => 'RIPE NCC'];

    public function __construct(
        private readonly IpDns $dns,
        private readonly HostResolver $resolver,
        private readonly RdapClient $rdap,
        private readonly RipeStat $ripeStat,
        private readonly PeeringDb $peeringDb,
        private readonly Shodan $shodan,
        private readonly TorExits $tor,
        private readonly CloudRanges $cloud,
        private readonly GeoLite $geoLite,
    ) {}

    /**
     * Asks every source about the address.
     *
     * @param  string  $ip  a public address in its short form
     * @return array{ip: string, version: string, sections: array<string, array<string, mixed>>} each section has a title, the source it
     *                                                                                           came from, worded to follow "From", and the problem that stopped it, if any
     */
    public function build(string $ip): array
    {
        $routing = $this->section($ip, 'Routing', 'Team Cymru', fn () => $this->routing($ip));
        $key = $this->geoLite->key();
        $location = $key === null ? [] : ['location' => $this->section($ip, 'Location', 'MaxMind GeoLite2', fn () => $this->geoLite->lookup($ip, $key))];

        return [
            'ip' => $ip,
            'version' => self::isV4($ip) ? 'IPv4' : 'IPv6',
            'sections' => [
                'reverse' => $this->section($ip, 'Reverse name', "this server's resolver", fn () => $this->reverse($ip)),
                'network' => $this->section($ip, 'Network', "the registry's RDAP record", fn () => $this->network($ip)),
                ...$location,
                'routing' => $routing,
                'bgp' => $this->section($ip, 'BGP and RPKI', 'RIPEstat', fn () => $this->ripeStat->lookup($ip)),
                'asn' => $this->section($ip, 'AS owner', "the AS's RDAP record", fn () => $this->asOwner(self::origin($routing))),
                'peeringdb' => $this->section($ip, 'PeeringDB', 'PeeringDB', fn () => ($asn = self::origin($routing)) === null ? ['asn' => null] : $this->peeringDb->lookup($asn)),
                'reputation' => $this->section($ip, 'Reputation', 'DNS blocklists', fn () => $this->reputation($ip)),
                'tor' => $this->section($ip, 'Tor', "the Tor Project's exit list", fn () => $this->tor->lookup($ip)),
                'shodan' => $this->section($ip, 'Open ports and CVEs', 'Shodan InternetDB', fn () => $this->shodan->lookup($ip)),
                'cloud' => $this->section($ip, 'Cloud ranges', "the cloud providers' published ranges", fn () => $this->cloud->lookup($ip)),
            ],
        ];
    }

    /**
     * Rules a saved lookup meets, so it is drawn the same as a fresh one. Unknown keys are left out of what passes, and a
     * section that could not be read keeps only its title, source and problem.
     *
     * @return array<string, string>
     */
    public static function savedRules(string $prefix): array
    {
        $text = 'present|nullable|string';
        $rdap = ['registry' => $text, 'name' => $text, 'handle' => $text, 'country' => $text, 'owner' => $text, 'abuse' => 'present|array', 'abuse.*' => 'string',
            'registered' => $text, 'updated' => $text];
        // Each section's facts, as a rule or a rule and the key whose null value leaves the fact out.
        $facts = [
            'reverse' => ['names' => 'present|array', 'names.*.name' => 'present|string', 'names.*.confirmed' => 'required|boolean'],
            'network' => $rdap + ['range' => $text, 'cidrs' => 'present|array', 'cidrs.*' => 'string', 'type' => $text],
            'location' => ['place' => $text, 'coordinates' => $text, 'time_zone' => $text, 'postal' => $text],
            'routing' => ['route' => 'present|nullable|array', 'route.asns' => ['required|array', 'route'], 'route.asns.*.asn' => ['required|integer', 'route'],
                'route.asns.*.name' => [$text, 'route'], 'route.prefix' => [$text, 'route'], 'route.country' => [$text, 'route'], 'route.registry' => [$text, 'route'],
                'route.allocated' => [$text, 'route']],
            'bgp' => ['route' => 'present|nullable|array', 'route.prefix' => [$text, 'route'], 'route.asns' => ['present|array', 'route'],
                'route.asns.*.asn' => ['required|integer', 'route'], 'route.asns.*.holder' => [$text, 'route'], 'route.seeing' => ['present|nullable|integer', 'route'],
                'route.peers' => ['present|nullable|integer', 'route'], 'route.first_seen' => [$text, 'route'], 'route.last_seen' => [$text, 'route'],
                'route.rpki' => [$text, 'route'], 'route.roas' => ['present|array', 'route'], 'route.roas.*.origin' => [$text, 'route'],
                'route.roas.*.prefix' => [$text, 'route'], 'route.roas.*.max_length' => [$text, 'route'], 'route.announced' => ['required|integer', 'route'],
                'route.neighbors.upstream' => ['present|array', 'route'], 'route.neighbors.upstream.*' => ['integer', 'route'],
                'route.neighbors.downstream' => ['present|array', 'route'], 'route.neighbors.downstream.*' => ['integer', 'route'],
                'route.neighbors.more.upstream' => ['required|integer', 'route'], 'route.neighbors.more.downstream' => ['required|integer', 'route']],
            'asn' => ['asn' => 'present|nullable|integer'] + array_map(fn (string $rule) => [$rule, 'asn'], $rdap),
            'peeringdb' => ['asn' => 'present|nullable|integer', 'network' => ['present|nullable|array', 'asn'], 'network.name' => [$text, 'network'],
                'network.type' => [$text, 'network'], 'network.policy' => [$text, 'network'], 'network.website' => [$text, 'network'],
                'network.exchanges' => ['present|array', 'network'], 'network.exchanges.*' => ['string', 'network'], 'network.more_exchanges' => ['required|integer', 'network'],
                'network.facilities' => ['present|array', 'network'], 'network.facilities.*' => ['string', 'network'], 'network.more_facilities' => ['required|integer', 'network']],
            'reputation' => ['checked' => 'required|boolean', 'lists' => 'present|array', 'lists.*.name' => 'required|string',
                'lists.*.status' => 'required|in:clear,listed,refused,unknown,unanswered'],
            'tor' => ['exit' => 'required|boolean'],
            'shodan' => array_merge(...array_map(fn (string $field) => [$field => 'present|array', "{$field}.*" => 'string', "more_{$field}" => 'required|integer'],
                ['ports', 'hostnames', 'tags', 'cpes', 'vulns'])),
            'cloud' => ['lists' => 'present|array', 'lists.*.provider' => 'required|string', 'lists.*.status' => 'required|in:in,out,unanswered',
                'lists.*.matches' => 'present|array', 'lists.*.matches.*' => 'string'],
        ];

        $rules = [$prefix => 'required|array', "{$prefix}.ip" => 'required|ip', "{$prefix}.version" => 'required|in:IPv4,IPv6', "{$prefix}.sections" => 'required|array'];
        foreach ($facts as $key => $section) {
            $at = "{$prefix}.sections.{$key}";
            $optional = $key === 'location' ? "exclude_without:{$at}|" : '';
            $rules[$at] = $key === 'location' ? 'sometimes|array' : 'required|array';
            $rules["{$at}.title"] = $optional.'required|string';
            $rules["{$at}.source"] = $optional.'required|string';
            $rules["{$at}.problem"] = $optional.'present|nullable|string';
            foreach ($section as $fact => $rule) {
                [$rule, $guard] = is_array($rule) ? $rule : [$rule, null];
                $rules["{$at}.{$fact}"] = $optional."exclude_unless:{$at}.problem,null|".($guard === null ? '' : "exclude_without:{$at}.{$guard}|").$rule;
            }
        }

        return $rules;
    }

    /**
     * Whether a source of a built lookup could not be read: a section with a problem, or a blocklist or cloud list that
     * did not answer.
     *
     * @param  array{sections: array<string, array<string, mixed>>}  $found
     */
    public static function incomplete(array $found): bool
    {
        foreach ($found['sections'] as $section) {
            if ($section['problem'] !== null || in_array('unanswered', array_column($section['lists'] ?? [], 'status'), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One source's section, or the reason it could not be read, which is also logged.
     *
     * @param  Closure(): array<string, mixed>  $ask
     * @return array<string, mixed>
     */
    private function section(string $ip, string $title, string $source, Closure $ask): array
    {
        try {
            return ['title' => $title, 'source' => $source, 'problem' => null] + $ask();
        } catch (CheckFailed $e) {
            CheckService::log('IP lookup source failed', $e, ['asked' => $ip, 'source' => $title]);

            return ['title' => $title, 'source' => $source, 'problem' => $e->getMessage()];
        }
    }

    /**
     * The address's reverse names, each marked whether it points back to the address.
     *
     * @return array{names: list<array{name: string, confirmed: bool}>}
     *
     * @throws CheckFailed
     */
    private function reverse(string $ip): array
    {
        $hosts = array_slice(array_values(array_unique($this->dns->ptr(self::reverseName($ip)))), 0, self::MAX_NAMES);

        return ['names' => array_map(fn (string $host) => ['name' => self::text($host) ?? '', 'confirmed' => in_array(inet_pton($ip),
            array_map(fn (string $address) => @inet_pton($address), $this->resolver->addresses($host)), true)], $hosts)];
    }

    /**
     * The network block the address sits in, from its registry's RDAP record.
     *
     * @return array<string, mixed>
     *
     * @throws CheckFailed
     */
    private function network(string $ip): array
    {
        try {
            $base = $this->rdap->ipServerFor($ip);
        } catch (RefusedHost|ConnectionException|BootstrapUnavailable $e) {
            throw new CheckFailed('The list of address registries could not be loaded. Try again in a few minutes.', $e instanceof BootstrapUnavailable ? $e->response : $e);
        }
        [$url, $json, $facts] = $this->record($base, 'ip/'.$ip, 'address');
        $text = fn (string $key) => is_scalar($json[$key] ?? null) ? self::text((string) $json[$key]) : null;

        return [
            'registry' => self::registry($url),
            'name' => $text('name'),
            'handle' => $text('handle'),
            'range' => $text('startAddress') !== null && $text('endAddress') !== null ? $text('startAddress').' to '.$text('endAddress') : null,
            'cidrs' => self::cidrs($json),
            'type' => $text('type'),
            ...$facts,
        ];
    }

    /**
     * The RDAP record of the AS that announces the address, from the registry that holds its number.
     *
     * @return array<string, mixed>
     *
     * @throws CheckFailed
     */
    private function asOwner(?int $asn): array
    {
        if ($asn === null) {
            return ['asn' => null];
        }
        try {
            $base = $this->rdap->asnServerFor($asn);
        } catch (RefusedHost|ConnectionException|BootstrapUnavailable $e) {
            throw new CheckFailed('The list of AS registries could not be loaded. Try again in a few minutes.', $e instanceof BootstrapUnavailable ? $e->response : $e);
        }
        [$url, $json, $facts] = $this->record($base, 'autnum/'.$asn, 'AS');

        return ['asn' => $asn, 'registry' => self::registry($url), 'name' => is_scalar($json['name'] ?? null) ? self::text((string) $json['name']) : null,
            'handle' => is_scalar($json['handle'] ?? null) ? self::text((string) $json['handle']) : null, ...$facts];
    }

    /**
     * A record from an RDAP server, and the facts every RDAP record shares: owner, abuse contact, country and dates.
     *
     * @param  string|null  $base  the registry's RDAP base URL; null when none is listed
     * @param  string  $what  what was asked about, as the failure names it
     * @return array{0: string, 1: array<mixed>, 2: array{country: ?string, owner: ?string, abuse: list<string>, registered: ?string, updated: ?string}}
     *
     * @throws CheckFailed
     */
    private function record(?string $base, string $path, string $what): array
    {
        if ($base === null) {
            throw new CheckFailed("No registry is listed for this {$what}.");
        }

        $url = rtrim($base, '/').'/'.$path;
        try {
            $response = $this->rdap->get($url);
        } catch (RefusedHost $e) {
            throw new CheckFailed("The registry was not asked: {$e->host} has no public address.", $e);
        } catch (ConnectionException $e) {
            throw new CheckFailed('The registry did not answer. Try again in a few minutes.', $e);
        }
        if ($response->status() === 404) {
            throw new CheckFailed("The registry has no record of this {$what}.", $response);
        }
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            throw new CheckFailed("The registry answered with an error ({$response->status()}). Try again in a few minutes.", $response);
        }

        $record = new RdapRecord($json);
        $entities = self::entities(is_array($json['entities'] ?? null) ? $json['entities'] : []);
        $owner = collect($entities)->first(fn (array $entity) => $entity['top'] && in_array('registrant', $entity['roles'], true))
            ?? collect($entities)->first(fn (array $entity) => $entity['top']);

        return [$url, $json, [
            'country' => is_scalar($json['country'] ?? null) ? self::text((string) $json['country']) : null,
            'owner' => $owner['name'] ?? null,
            'abuse' => array_values(array_unique(array_merge(...array_map(fn (array $entity) => $entity['emails'],
                array_filter($entities, fn (array $entity) => in_array('abuse', $entity['roles'], true)))))),
            'registered' => self::day($record->registered()),
            'updated' => self::day($record->updated()),
        ]];
    }

    /**
     * The first AS that announces the address, as Routing found it.
     *
     * @param  array<string, mixed>  $routing  the Routing section
     *
     * @throws CheckFailed when Routing could not be read
     */
    private static function origin(array $routing): ?int
    {
        if ($routing['problem'] !== null) {
            throw new CheckFailed('The announcing AS is not known, since Routing could not be read.', $routing['problem']);
        }

        return $routing['route']['asns'][0]['asn'] ?? null;
    }

    /**
     * The route that carries the address and the ASes that announce it, from Team Cymru over DNS.
     *
     * @return array{route: array{asns: list<array{asn: int, name: ?string}>, prefix: ?string, country: ?string, registry: ?string, allocated: ?string}|null}
     *
     * @throws CheckFailed
     */
    private function routing(string $ip): array
    {
        $name = self::isV4($ip)
            ? self::reversed($ip).'.origin.asn.cymru.com'
            : substr(self::reverseName($ip), 0, -strlen('.ip6.arpa')).'.origin6.asn.cymru.com';
        $fields = $this->fields($name);
        $asns = array_slice(array_values(array_filter(array_map('intval', preg_split('/\s+/', $fields[0] ?? '') ?: []), fn (int $asn) => $asn > 0)), 0, 3);
        if ($asns === []) {
            return ['route' => null];
        }

        return ['route' => [
            'asns' => array_map(fn (int $asn) => ['asn' => $asn, 'name' => $this->fields("AS{$asn}.asn.cymru.com")[4] ?? null], $asns),
            'prefix' => $fields[1] ?? null,
            'country' => $fields[2] ?? null,
            'registry' => isset($fields[3]) ? self::REGISTRIES[preg_replace('/ncc$/', '', strtolower($fields[3]))] ?? strtoupper($fields[3]) : null,
            'allocated' => $fields[4] ?? null,
        ]];
    }

    /**
     * The pipe separated fields of the first TXT record at $name, each cleaned to show.
     *
     * @return list<string|null>
     *
     * @throws CheckFailed
     */
    private function fields(string $name): array
    {
        $texts = $this->dns->txt($name);

        return $texts === [] ? [] : array_map(fn (string $field) => self::text($field), explode('|', $texts[0]));
    }

    /**
     * Each blocklist's answer for an IPv4 address. A list whose zone did not answer is named so and logged, and the
     * others still show. An answer in 127.255.255.0/24 is a list refusing the question, not a listing.
     *
     * @return array{checked: bool, lists: list<array{name: string, status: string}>}
     */
    private function reputation(string $ip): array
    {
        if (! self::isV4($ip)) {
            return ['checked' => false, 'lists' => []];
        }

        $reversed = self::reversed($ip);
        $lists = [];
        foreach (self::BLOCKLISTS as $zone => $name) {
            try {
                $codes = $this->dns->a("{$reversed}.{$zone}");
            } catch (CheckFailed $e) {
                CheckService::log('IP lookup source failed', $e, ['asked' => $ip, 'source' => $name]);
                $lists[] = ['name' => $name, 'status' => 'unanswered'];

                continue;
            }
            $status = match (true) {
                $codes === [] => 'clear',
                array_filter($codes, fn (string $code) => ! IpUtils::checkIp($code, '127.255.255.0/24')) === [] => 'refused',
                array_filter($codes, fn (string $code) => IpUtils::checkIp($code, '127.0.0.0/8')) !== [] => 'listed',
                default => 'unknown',
            };
            if (in_array($status, ['refused', 'unknown'], true)) {
                $answer = 'answered '.implode(', ', $codes).($status === 'refused' ? ', refusing this server' : ', which is not a listing code');
                CheckService::log('IP lookup source failed', new CheckFailed("{$name} gave no usable answer.", $answer), ['asked' => $ip, 'source' => $name]);
            }
            $lists[] = ['name' => $name, 'status' => $status];
        }

        return ['checked' => true, 'lists' => $lists];
    }

    /**
     * Every contact in a record, nested ones included, with its roles, name and email addresses.
     *
     * @param  array<mixed>  $entities
     * @return list<array{top: bool, roles: list<string>, name: ?string, emails: list<string>}>
     */
    private static function entities(array $entities, bool $top = true, int $depth = 0): array
    {
        $found = [];
        foreach (array_filter($entities, 'is_array') as $entity) {
            $name = null;
            $emails = [];
            foreach (is_array($entity['vcardArray'][1] ?? null) ? $entity['vcardArray'][1] : [] as $property) {
                if (! is_array($property) || ! is_string($property[3] ?? null)) {
                    continue;
                }
                if (($property[0] ?? null) === 'fn') {
                    $name ??= self::text($property[3]);
                } elseif (($property[0] ?? null) === 'email') {
                    $emails[] = self::text($property[3]);
                }
            }
            $roles = is_array($entity['roles'] ?? null) ? array_values(array_filter($entity['roles'], 'is_string')) : [];
            $found[] = ['top' => $top, 'roles' => $roles, 'name' => $name, 'emails' => array_values(array_filter($emails))];
            if ($depth < 3 && is_array($entity['entities'] ?? null)) {
                array_push($found, ...self::entities($entity['entities'], false, $depth + 1));
            }
        }

        return $found;
    }

    /**
     * The CIDR blocks an RDAP network record lists.
     *
     * @param  array<mixed>  $json
     * @return list<string>
     */
    private static function cidrs(array $json): array
    {
        $cidrs = [];
        foreach (is_array($json['cidr0_cidrs'] ?? null) ? $json['cidr0_cidrs'] : [] as $cidr) {
            $prefix = is_array($cidr) ? ($cidr['v4prefix'] ?? $cidr['v6prefix'] ?? null) : null;
            if (is_string($prefix) && filter_var($prefix, FILTER_VALIDATE_IP) !== false && is_numeric($cidr['length'] ?? null)) {
                $cidrs[] = $prefix.'/'.(int) $cidr['length'];
            }
        }

        return $cidrs;
    }

    /** The registry's name, or the server's host when it is not one of the five. */
    private static function registry(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (explode('.', $host) as $label) {
            if (isset(self::REGISTRIES[$label])) {
                return self::REGISTRIES[$label];
            }
        }

        return $host;
    }

    /** The name a PTR record for $ip is published under, in in-addr.arpa or ip6.arpa. */
    private static function reverseName(string $ip): string
    {
        return self::isV4($ip)
            ? self::reversed($ip).'.in-addr.arpa'
            : implode('.', array_reverse(str_split(bin2hex((string) inet_pton($ip))))).'.ip6.arpa';
    }

    /** An IPv4 address with its octets in reverse order, as DNS based lookups ask for it. */
    private static function reversed(string $ip): string
    {
        return implode('.', array_reverse(explode('.', $ip)));
    }

    /** Whether the address is IPv4. */
    private static function isV4(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    /** An RDAP date as a day to show; null when there is none or it cannot be read. */
    public static function day(?string $value): ?string
    {
        return $value === null ? null : rescue(fn () => Carbon::parse($value)->toFormattedDateString(), report: false);
    }

    /** Text from a source, as one line of valid UTF-8 without control characters. */
    public static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', mb_scrub($value, 'UTF-8')));

        return $value === '' ? null : Str::limit($value, 200);
    }
}
