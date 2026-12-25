<?php

namespace App\Services\Checks\Ip;

use App\Models\GeoLiteKey;
use App\Services\Checks\CheckFailed;

/** Where an address roughly is, from MaxMind's GeoLite2 City web service, asked with the company's own account. */
class GeoLite
{
    private const URL = 'https://geolite.info/geoip/v2.1/city/';

    public function __construct(private readonly SourceHttp $http) {}

    /** The current company's GeoLite2 account; null when it has none or no company is set. */
    public function key(): ?GeoLiteKey
    {
        return GeoLiteKey::query()->first();
    }

    /**
     * @param  string  $ip  a public address in its short form
     * @return array{place: ?string, coordinates: ?string, time_zone: ?string, postal: ?string}
     *
     * @throws CheckFailed when GeoLite2 was not asked, refused the account, did not answer or answered with an error
     */
    public function lookup(string $ip, GeoLiteKey $key): array
    {
        $response = $this->http->get('MaxMind GeoLite2', self::URL.$ip, basicAuth: [(string) $key->account_id, (string) $key->license_key]);
        if (in_array($response->status(), [401, 403], true)) {
            throw new CheckFailed('MaxMind refused the GeoLite2 account ID or license key. An admin can enter them again under Administration, IP location.', $response);
        }
        $json = $response->notFound() ? [] : SourceHttp::decoded('MaxMind GeoLite2', $response);
        $name = fn (mixed $place) => is_array($place) && is_scalar($place['names']['en'] ?? null) ? IpReport::text((string) $place['names']['en']) : null;
        $location = is_array($json['location'] ?? null) ? $json['location'] : [];
        $latitude = is_numeric($location['latitude'] ?? null) ? (float) $location['latitude'] : null;
        $longitude = is_numeric($location['longitude'] ?? null) ? (float) $location['longitude'] : null;
        $radius = is_numeric($location['accuracy_radius'] ?? null) ? (int) $location['accuracy_radius'] : null;
        $place = array_filter([$name($json['city'] ?? null), $name($json['subdivisions'][0] ?? null), $name($json['country'] ?? null)]);

        return [
            'place' => $place === [] ? null : implode(', ', $place),
            'coordinates' => $latitude === null || $longitude === null ? null : "{$latitude}, {$longitude}".($radius === null ? '' : ", within {$radius} km"),
            'time_zone' => is_scalar($location['time_zone'] ?? null) ? IpReport::text((string) $location['time_zone']) : null,
            'postal' => is_scalar($json['postal']['code'] ?? null) ? IpReport::text((string) $json['postal']['code']) : null,
        ];
    }
}
