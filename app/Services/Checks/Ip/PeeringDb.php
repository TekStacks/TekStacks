<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;

/** The PeeringDB record of an AS: its type, peering policy, website, exchanges and facilities, or that it is not listed. */
class PeeringDb
{
    private const URL = 'https://www.peeringdb.com/api/net';

    /** The most exchanges and facilities shown. */
    private const MAX_ROWS = 10;

    public function __construct(private readonly SourceHttp $http) {}

    /**
     * @return array{asn: int, network: array<string, mixed>|null} null when PeeringDB does not list the AS
     *
     * @throws CheckFailed when PeeringDB was not asked, did not answer or answered with an error
     */
    public function lookup(int $asn): array
    {
        $records = $this->http->json('PeeringDB', self::URL, ['asn' => (string) $asn, 'depth' => 2])['data'] ?? null;
        if (! is_array($records)) {
            throw new CheckFailed('PeeringDB answered with something other than a list of networks.', 'no data list');
        }
        $net = $records[0] ?? null;
        if (! is_array($net)) {
            return ['asn' => $asn, 'network' => null];
        }

        $text = fn (array $from, string $key) => is_scalar($from[$key] ?? null) ? IpReport::text((string) $from[$key]) : null;
        $types = is_array($net['info_types'] ?? null) ? array_filter($net['info_types'], fn ($type) => is_string($type) && $type !== '') : [];
        $rows = fn (string $key) => array_values(array_filter(is_array($net[$key] ?? null) ? $net[$key] : [], 'is_array'));
        $exchanges = array_map(fn (array $port) => implode(', ', array_filter([$text($port, 'name'), self::speed($port['speed'] ?? null)])), $rows('netixlan_set'));
        $facilities = array_map(fn (array $facility) => implode(', ', array_filter([$text($facility, 'name'), $text($facility, 'city'), $text($facility, 'country')])), $rows('netfac_set'));

        return ['asn' => $asn, 'network' => [
            'name' => $text($net, 'name'),
            'type' => $types !== [] ? IpReport::text(implode(', ', $types)) : $text($net, 'info_type'),
            'policy' => $text($net, 'policy_general'),
            'website' => $text($net, 'website'),
            'exchanges' => array_slice(array_values(array_filter($exchanges)), 0, self::MAX_ROWS),
            'more_exchanges' => max(0, count(array_filter($exchanges)) - self::MAX_ROWS),
            'facilities' => array_slice(array_values(array_filter($facilities)), 0, self::MAX_ROWS),
            'more_facilities' => max(0, count(array_filter($facilities)) - self::MAX_ROWS),
        ]];
    }

    /** A port speed PeeringDB gives in megabits a second, worded to show. */
    private static function speed(mixed $mbps): ?string
    {
        if (! is_numeric($mbps) || (int) $mbps <= 0) {
            return null;
        }

        return (int) $mbps >= 1000 ? rtrim(rtrim(number_format((int) $mbps / 1000, 1), '0'), '.').' Gbps' : (int) $mbps.' Mbps';
    }
}
