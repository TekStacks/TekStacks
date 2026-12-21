<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Hostname
{
    /**
     * Lowercase, with any scheme, port, path and trailing dot removed: "https://Assets.Acme.com./x" is assets.acme.com.
     */
    public static function normalize(string $hostname): string
    {
        $hostname = Str::lower(trim($hostname));
        $host = parse_url(str_contains($hostname, '://') ? $hostname : 'https://'.$hostname, PHP_URL_HOST);

        return rtrim($host ?: $hostname, '.');
    }
}
