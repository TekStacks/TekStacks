<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;

/**
 * The route covering an address as RIPEstat's data API sees it: the prefix and its origin, how many RIS peers see it,
 * the RPKI validity of the origin and prefix, and the origin AS's prefixes and neighbors. The prefix overview is asked
 * first, then the rest about its first origin.
 */
class RipeStat
{
    private const URL = 'https://stat.ripe.net/data/';

    /** The name RIPEstat is told its questions come from. */
    private const SOURCE_APP = 'tekstacks';

    /** The most neighbors shown on each side. */
    private const MAX_NEIGHBORS = 10;

    public function __construct(private readonly SourceHttp $http) {}

    /**
     * @param  string  $ip  a public address in its short form
     * @return array{route: array<string, mixed>|null} null when RIPEstat sees no route announced for the address
     *
     * @throws CheckFailed when RIPEstat was not asked, did not answer or answered with an error
     */
    public function lookup(string $ip): array
    {
        $overview = $this->data('prefix-overview', ['resource' => $ip]);
        $prefix = IpReport::text(is_string($overview['resource'] ?? null) ? $overview['resource'] : null);
        $asns = [];
        foreach (is_array($overview['asns'] ?? null) ? $overview['asns'] : [] as $as) {
            if (is_array($as) && is_numeric($as['asn'] ?? null)) {
                $asns[] = ['asn' => (int) $as['asn'], 'holder' => IpReport::text(is_string($as['holder'] ?? null) ? $as['holder'] : null)];
            }
        }
        if (($overview['announced'] ?? false) !== true || $asns === [] || $prefix === null || ! str_contains($prefix, '/')) {
            return ['route' => null];
        }

        $origin = $asns[0]['asn'];
        $status = $this->data('routing-status', ['resource' => $prefix]);
        $rpki = $this->data('rpki-validation', ['resource' => "AS{$origin}", 'prefix' => $prefix]);
        $prefixes = $this->data('announced-prefixes', ['resource' => "AS{$origin}"]);
        $neighbours = $this->data('asn-neighbours', ['resource' => "AS{$origin}"]);

        $text = fn (mixed $from, string $key) => is_array($from) && is_scalar($from[$key] ?? null) ? IpReport::text((string) $from[$key]) : null;
        $visibility = $status['visibility'][filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 'v4' : 'v6'] ?? [];
        $count = fn (string $key) => is_array($visibility) && is_numeric($visibility[$key] ?? null) ? (int) $visibility[$key] : null;

        return ['route' => [
            'prefix' => $prefix,
            'asns' => $asns,
            'seeing' => $count('ris_peers_seeing'),
            'peers' => $count('total_ris_peers'),
            'first_seen' => IpReport::day($text($status['first_seen'] ?? null, 'time')),
            'last_seen' => IpReport::day($text($status['last_seen'] ?? null, 'time')),
            'rpki' => $text($rpki, 'status'),
            'roas' => array_values(array_map(fn (array $roa) => ['origin' => $text($roa, 'origin'), 'prefix' => $text($roa, 'prefix'), 'max_length' => $text($roa, 'max_length')],
                array_filter(is_array($rpki['validating_roas'] ?? null) ? $rpki['validating_roas'] : [], 'is_array'))),
            'announced' => count(array_filter(is_array($prefixes['prefixes'] ?? null) ? $prefixes['prefixes'] : [], 'is_array')),
            'neighbors' => self::neighbors(is_array($neighbours['neighbours'] ?? null) ? $neighbours['neighbours'] : []),
        ]];
    }

    /**
     * The origin AS's neighbors by side: upstream (left of it in the AS paths RIS sees) and downstream (right of it).
     *
     * @param  array<mixed>  $neighbours
     * @return array{upstream: list<int>, downstream: list<int>, more: array{upstream: int, downstream: int}}
     */
    private static function neighbors(array $neighbours): array
    {
        $sides = ['upstream' => [], 'downstream' => []];
        foreach ($neighbours as $neighbour) {
            $side = ['left' => 'upstream', 'right' => 'downstream'][is_array($neighbour) ? ($neighbour['type'] ?? '') : ''] ?? null;
            if ($side !== null && is_numeric($neighbour['asn'] ?? null)) {
                $sides[$side][] = (int) $neighbour['asn'];
            }
        }

        return [
            'upstream' => array_slice($sides['upstream'], 0, self::MAX_NEIGHBORS),
            'downstream' => array_slice($sides['downstream'], 0, self::MAX_NEIGHBORS),
            'more' => ['upstream' => max(0, count($sides['upstream']) - self::MAX_NEIGHBORS), 'downstream' => max(0, count($sides['downstream']) - self::MAX_NEIGHBORS)],
        ];
    }

    /**
     * The data of one RIPEstat answer.
     *
     * @param  array<string, string>  $query
     * @return array<mixed>
     *
     * @throws CheckFailed when RIPEstat was not asked, did not answer or answered with an error
     */
    private function data(string $endpoint, array $query): array
    {
        $json = $this->http->json('RIPEstat', self::URL."{$endpoint}/data.json", [...$query, 'sourceapp' => self::SOURCE_APP]);
        if (($json['status'] ?? null) !== 'ok' || ! is_array($json['data'] ?? null)) {
            throw new CheckFailed('RIPEstat could not answer. Try again in a few minutes.', is_scalar($json['message'] ?? null) ? (string) $json['message'] : 'status '.json_encode($json['status'] ?? null));
        }

        return $json['data'];
    }
}
