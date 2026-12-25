<?php

namespace App\Support;

/** A domain name as a person types or pastes it into a lookup tool. */
final class TypedDomain
{
    private const HOST = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    /** The domain a person typed, lowercase without a scheme, path, leading www. or final dot; null when it is not a domain name. */
    public static function clean(string $typed): ?string
    {
        $domain = strtolower(trim($typed));
        $domain = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $domain);
        $domain = rtrim(explode('/', $domain, 2)[0], '.');
        // A pasted web address names the site; the domain is the one under it.
        if (str_starts_with($domain, 'www.') && substr_count($domain, '.') > 1) {
            $domain = substr($domain, 4);
        }
        if ($domain !== '' && preg_match('/[^\x00-\x7f]/', $domain) && function_exists('idn_to_ascii')) {
            $domain = (string) idn_to_ascii($domain);
        }

        return strlen($domain) <= 253 && preg_match(self::HOST, $domain) && filter_var($domain, FILTER_VALIDATE_IP) === false ? $domain : null;
    }
}
