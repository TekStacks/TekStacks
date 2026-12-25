<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether an address is on the public internet, so TekStacks never dials its own private network on a customer's say
 * so.
 */
final class PublicAddress
{
    /** Private, loopback, link local, carrier NAT, documentation, multicast and other special purpose IPv4 ranges. */
    private const REFUSED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4',
    ];

    /**
     * The same for IPv6, including the ranges that carry an IPv4 address inside them (mapped, NAT64, 6to4 and Teredo),
     * which could otherwise reach a refused IPv4 address.
     */
    private const REFUSED_V6 = [
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
        '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    public static function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        return ! IpUtils::checkIp($ip, filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? self::REFUSED_V4 : self::REFUSED_V6);
    }
}
