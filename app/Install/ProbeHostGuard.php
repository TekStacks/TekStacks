<?php

namespace App\Install;

use Illuminate\Support\Facades\Log;

/**
 * The installer's guard on the hosts it connects to. The connection test opens a real socket to a host the token holder types, so a host that is, or resolves to, a link-local or cloud
 * metadata address is refused before any connection: 169.254.0.0/16, fe80::/10, AWS's fd00:ec2::254, Alibaba's
 * 100.100.100.200, and the metadata names. Private and loopback addresses are the normal self-hosted case and stay
 * allowed. A name that does not resolve is allowed here; the connection test then fails to reach it.
 */
class ProbeHostGuard
{
    private const METADATA_NAMES = ['metadata', 'metadata.google.internal', 'metadata.goog'];

    private const METADATA_ADDRESSES = ['fd00:ec2::254', '100.100.100.200'];

    public static function refuses(string $host): bool
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host === '') {
            return false;
        }
        if (in_array($host, self::METADATA_NAMES, true)) {
            return true;
        }

        foreach (self::addresses($host) as $address) {
            if (self::linkLocalOrMetadata($address)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the host itself when it is an address, else every IPv4 and IPv6 address it resolves to */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $addresses = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $addresses[] = $record['ipv6'];
        }
        if ($addresses === []) {
            Log::warning('DNS lookup found no address', ['host' => $host]);
        }

        return $addresses;
    }

    private static function linkLocalOrMetadata(string $address): bool
    {
        $binary = @inet_pton($address);
        if ($binary === false) {
            return false;
        }
        // An IPv4 address mapped into IPv6 (::ffff:169.254.169.254) is the IPv4 address.
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            $binary = substr($binary, 12);
        }
        if (in_array(inet_ntop($binary), self::METADATA_ADDRESSES, true)) {
            return true;
        }

        if (strlen($binary) === 4) {
            return ord($binary[0]) === 169 && ord($binary[1]) === 254;
        }

        return ord($binary[0]) === 0xFE && (ord($binary[1]) & 0xC0) === 0x80;
    }
}
