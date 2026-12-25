<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;

/**
 * The open ports, host names, tags, software and known CVEs Shodan InternetDB has for an address. InternetDB answers
 * 404 for an address it knows nothing about, which reads as none known.
 */
class Shodan
{
    private const URL = 'https://internetdb.shodan.io/';

    /** The fields shown, in order. */
    private const FIELDS = ['ports', 'hostnames', 'tags', 'cpes', 'vulns'];

    /** The most values shown of each field. */
    private const MAX_VALUES = 30;

    public function __construct(private readonly SourceHttp $http) {}

    /**
     * @param  string  $ip  a public address in its short form
     * @return array<string, list<string>> each field's values, with its count beyond those shown under more_<field>
     *
     * @throws CheckFailed when InternetDB was not asked, did not answer or answered with an error
     */
    public function lookup(string $ip): array
    {
        $response = $this->http->get('Shodan InternetDB', self::URL.$ip);
        $json = $response->notFound() ? [] : SourceHttp::decoded('Shodan InternetDB', $response);

        $found = [];
        foreach (self::FIELDS as $field) {
            $values = array_values(array_filter(array_map(fn ($value) => is_scalar($value) ? IpReport::text((string) $value) : null,
                is_array($json[$field] ?? null) ? $json[$field] : [])));
            $found[$field] = array_slice($values, 0, self::MAX_VALUES);
            $found["more_{$field}"] = max(0, count($values) - self::MAX_VALUES);
        }

        return $found;
    }
}
