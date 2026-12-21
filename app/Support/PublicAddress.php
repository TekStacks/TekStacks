<?php

namespace App\Support;

/**
 * Whether an address is on the public internet, so TekStacks never dials its own private network on a customer's say
 * so.
 */
final class PublicAddress
{
    /** Shared address space for carrier NAT, which PHP's reserved range flag does not cover. */
    private const CGNAT = ['100.64.0.0', '100.127.255.255'];

    public static function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $long = ip2long($ip);

        return $long === false || $long < ip2long(self::CGNAT[0]) || $long > ip2long(self::CGNAT[1]);
    }
}
