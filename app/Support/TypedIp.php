<?php

namespace App\Support;

/** An IP address as a person types or pastes it into a lookup tool. */
final class TypedIp
{
    /** The address a person typed in its short, lowercase form, with or without brackets; null when it is not an IP address. */
    public static function clean(string $typed): ?string
    {
        $ip = trim($typed);
        if (preg_match('/^\[(.*)\]$/sD', $ip, $match) === 1) {
            $ip = $match[1];
        }

        return filter_var($ip, FILTER_VALIDATE_IP) === false ? null : (string) inet_ntop((string) inet_pton($ip));
    }
}
