<?php

namespace App\Maps;

use App\Support\OutboundFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use LogicException;

/**
 * OpenStreetMap, for a self-hosted install without a paid map service (MAP_PROVIDER=openstreetmap): raster street tiles
 * from a configurable tile server, loaded by the browser straight from it with OpenStreetMap's attribution, and
 * geocoding through Nominatim. Nothing is proxied, so no key exists and the map proxy passes nothing.
 */
class OpenStreetMap implements MapProvider
{
    public const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors';

    public function enabled(): bool
    {
        return filled($this->tiles());
    }

    /**
     * The coordinates of an address from Nominatim, or null when it finds nothing. Requests from every worker wait their
     * turn, a second apart, as Nominatim's usage policy asks.
     *
     * @return array{0: float, 1: float}|null [latitude, longitude]
     *
     * @throws RequestException|ConnectionException when Nominatim cannot be reached or refuses, so a job tries again
     */
    public function geocode(string $address): ?array
    {
        $address = trim($address);
        if ($address === '' || ! $this->enabled()) {
            return null;
        }

        $where = ['host' => (string) parse_url((string) config('services.location.openstreetmap.nominatim'), PHP_URL_HOST)];
        $response = Cache::lock('maps:nominatim', 30)->block(30, function () use ($address, $where) {
            $wait = (int) Cache::get('maps:nominatim:last', 0) + 1000 - now()->getTimestampMs();
            if ($wait > 0) {
                Sleep::for($wait)->milliseconds();
            }

            try {
                return Http::baseUrl(rtrim((string) config('services.location.openstreetmap.nominatim'), '/'))
                    ->withUserAgent($this->userAgent())->acceptJson()->timeout(10)
                    ->get('/search', ['q' => mb_substr($address, 0, 200), 'format' => 'jsonv2', 'limit' => 1])
                    ->throw();
            } catch (RequestException $e) {
                OutboundFailure::log('Geocoding failed', $e->response, $where);

                throw $e;
            } catch (ConnectionException $e) {
                OutboundFailure::log('Geocoding failed', $e, $where);

                throw $e;
            } finally {
                Cache::put('maps:nominatim:last', now()->getTimestampMs(), 60);
            }
        });

        if (! is_array($response->json())) {
            OutboundFailure::log('Geocoding reply refused', $response, $where);

            return null;
        }
        $place = $response->json('0');
        if (! is_array($place) || ! is_numeric($place['lat'] ?? null) || ! is_numeric($place['lon'] ?? null)) {
            Log::info('Geocoding found no place', $where);

            return null;
        }

        return [round((float) $place['lat'], 7), round((float) $place['lon'], 7)];
    }

    /** OpenStreetMap's own search for the address. */
    public function searchUrl(string $address): ?string
    {
        return 'https://www.openstreetmap.org/search?query='.rawurlencode($address);
    }

    public function proxyKind(string $path): ?string
    {
        return null;
    }

    public function proxy(string $path, ?string $colorScheme, string $proxyBase): array
    {
        throw new LogicException('OpenStreetMap tiles are not proxied.');
    }

    /**
     * One map type, the tile server's streets, as a MapLibre style the browser loads directly. The tiles are drawn the
     * same in light and dark.
     */
    public function browserConfig(Request $request): array
    {
        $style = [
            'version' => 8,
            'sources' => ['osm' => ['type' => 'raster', 'tiles' => [$this->tiles()], 'tileSize' => 256, 'maxzoom' => 19,
                'attribution' => self::ATTRIBUTION]],
            'layers' => [['id' => 'osm', 'type' => 'raster', 'source' => 'osm']],
        ];

        return ['styles' => ['standard' => ['label' => 'Standard', 'light' => $style, 'dark' => $style]], 'defaultStyle' => 'standard',
            'key' => null, 'host' => $this->origin($this->tiles())];
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** Who is asking, as Nominatim requires: OSM_USER_AGENT, else the install's name and address. */
    private function userAgent(): string
    {
        return (string) (config('services.location.openstreetmap.user_agent') ?: config('app.name').' ('.config('app.url').')');
    }

    private function tiles(): string
    {
        return (string) config('services.location.openstreetmap.tiles');
    }
}
