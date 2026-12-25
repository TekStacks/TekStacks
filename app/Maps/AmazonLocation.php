<?php

namespace App\Maps;

use App\Support\OutboundFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Amazon Location Service: geocoding a location's address, and the street map's style, sprites, glyphs and tiles.
 *
 * Two keys. The private key (services.location.aws.api_key) is used here on the server only: for geocoding, and by the
 * map proxy, which fetches the map for the browser and strips the key from everything it returns. The public key is map
 * reads only and referrer locked to the base domain, so a page on a company subdomain loads the map straight from
 * Amazon with it. On a custom domain, or with no public key (dev), the browser uses the proxy.
 */
class AmazonLocation implements MapProvider
{
    /**
     * The map types a person can pick, each Amazon style drawn light or dark with the theme (its color scheme):
     * Standard streets, Monochrome (quiet gray streets, so circuit lines stand out) and Hybrid (satellite imagery with
     * roads and labels). Amazon's Satellite style, imagery with no labels, is not offered: a network map needs place
     * names.
     */
    public const STYLES = ['standard' => 'Standard', 'monochrome' => 'Monochrome', 'hybrid' => 'Hybrid'];

    /** The type a map opens on until someone picks another. */
    public const DEFAULT_STYLE = 'standard';

    private const STYLE_NAMES = 'Standard|Monochrome|Hybrid';

    /**
     * What the proxy passes: a style descriptor, its sprites, glyphs, vector tiles and (for Hybrid) satellite tiles.
     * Nothing else reaches Amazon.
     */
    private const PATHS = [
        'descriptor' => '#^v2/styles/(?:'.self::STYLE_NAMES.')/descriptor$#',
        'sprite' => '#^v2/styles/(?:[A-Za-z0-9_-]{1,40}/)?(?:'.self::STYLE_NAMES.')/(?:Light|Dark)/[A-Za-z0-9]{1,20}/sprites/sprites(?:@2x)?\.(?:json|png)$#',
        'glyph' => '#^v2/glyphs/[A-Za-z0-9 ,_-]{1,120}/\d{1,5}-\d{1,5}\.pbf$#',
        'tile' => '#^v2/tiles/vector\.basemap/\d{1,2}/\d{1,7}/\d{1,7}$#',
        'imagery' => '#^v2/tiles/raster\.satellite/\d{1,2}/\d{1,7}/\d{1,7}$#',
    ];

    public function enabled(): bool
    {
        return filled($this->key());
    }

    /**
     * The coordinates of an address, or null when Amazon finds nothing for it.
     *
     * @return array{0: float, 1: float}|null [latitude, longitude]
     *
     * @throws RuntimeException when Amazon cannot be reached or refuses, so a job tries again; it never carries the key
     */
    public function geocode(string $address): ?array
    {
        $address = trim($address);
        if ($address === '' || ! $this->enabled()) {
            return null;
        }

        try {
            $response = Http::baseUrl("https://places.geo.{$this->region()}.amazonaws.com")
                ->withQueryParameters(['key' => $this->key()])
                ->acceptJson()->asJson()->timeout(10)
                ->post('/v2/geocode', ['QueryText' => mb_substr($address, 0, 200), 'MaxResults' => 1, 'Language' => 'en']);
        } catch (ConnectionException $e) {
            OutboundFailure::log('Geocoding failed', $e, ['region' => $this->region()], [$this->key()]);

            throw new RuntimeException('Amazon Location could not be reached to geocode an address.');
        }
        if ($response->failed()) {
            OutboundFailure::log('Geocoding failed', $response, ['region' => $this->region()], [$this->key()]);

            throw new RuntimeException("Amazon Location refused to geocode an address ({$response->status()}).");
        }

        if (! is_array($response->json('ResultItems'))) {
            OutboundFailure::log('Geocoding reply refused', $response, ['region' => $this->region()], [$this->key()]);

            return null;
        }
        $position = $response->json('ResultItems.0.Position');
        if (! is_array($position) || ! is_numeric($position[0] ?? null) || ! is_numeric($position[1] ?? null)) {
            Log::info('Geocoding found no place', ['region' => $this->region()]);

            return null;
        }

        return [round((float) $position[1], 7), round((float) $position[0], 7)];
    }

    /** A Google Maps search for the address: Amazon Location has no public map page of its own. */
    public function searchUrl(string $address): ?string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address);
    }

    /** Whether the proxy passes this path, and which kind it is. */
    public function proxyKind(string $path): ?string
    {
        if (str_contains($path, '..')) {
            return null;
        }
        foreach (self::PATHS as $kind => $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Fetches an allowed map path from Amazon with the private key. A style descriptor's own links are rewritten to
     * point back at $proxyBase, and every key is stripped from it.
     *
     * @return array{status: int, type: string, body: string}
     */
    public function proxy(string $path, ?string $colorScheme, string $proxyBase): array
    {
        $kind = $this->proxyKind($path);
        abort_if($kind === null || ! $this->enabled(), 404);

        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        $query = ['key' => $this->key()];
        if ($kind === 'descriptor') {
            $query['color-scheme'] = $colorScheme === 'Dark' ? 'Dark' : 'Light';
        }

        try {
            $response = Http::timeout(10)->withOptions(['allow_redirects' => false])->get($this->mapsHost().'/'.$encoded, $query);
        } catch (ConnectionException $e) {
            OutboundFailure::log('Map request failed', $e, ['path' => $path], [$this->key()]);

            return ['status' => 502, 'type' => 'text/plain', 'body' => ''];
        }
        if ($response->status() === 404) {
            Log::info('Map request found nothing', ['path' => $path]);
        } elseif (! $response->successful()) {
            OutboundFailure::log('Map request failed', $response, ['path' => $path], [$this->key()]);
        }

        $body = $response->body();
        if ($kind === 'descriptor' && $response->successful()) {
            $body = $this->rewrite($body, $proxyBase);
        }
        $body = $this->withoutKey($body);

        return ['status' => $response->successful() ? 200 : ($response->status() === 404 ? 404 : 502),
            'type' => $this->contentType($response, $kind), 'body' => $response->successful() || $response->status() === 404 ? $body : ''];
    }

    /**
     * The map's styles for the browser, by type and then light or dark: straight from Amazon with the public key on the
     * base domain, else the proxy. `key` is the public key or null; `host` is Amazon's, which the browser adds the
     * public key to.
     *
     * @return array{styles: array<string, array{label: string, light: string, dark: string}>, defaultStyle: string, key: ?string, host: string}
     */
    public function browserConfig(Request $request): array
    {
        $public = (string) config('services.location.aws.public_api_key');
        $base = (string) config('tenancy.base_domain');
        $direct = $public !== '' && $base !== '' && str_ends_with($request->getHost(), '.'.$base);

        $style = fn (string $name, string $scheme) => $direct
            ? $this->mapsHost().'/v2/styles/'.$name.'/descriptor?'.http_build_query(['key' => $public, 'color-scheme' => $scheme])
            : $request->getSchemeAndHttpHost().'/maps/v2/styles/'.$name.'/descriptor?'.http_build_query(['color-scheme' => $scheme]);

        $styles = [];
        foreach (self::STYLES as $type => $name) {
            $styles[$type] = ['label' => $name, 'light' => $style($name, 'Light'), 'dark' => $style($name, 'Dark')];
        }

        return ['styles' => $styles, 'defaultStyle' => self::DEFAULT_STYLE, 'key' => $direct ? $public : null, 'host' => $this->mapsHost()];
    }

    public function mapsHost(): string
    {
        return "https://maps.geo.{$this->region()}.amazonaws.com";
    }

    /** Amazon's links in a style descriptor, pointed at the proxy instead. */
    private function rewrite(string $json, string $proxyBase): string
    {
        return str_replace([$this->mapsHost().'/', str_replace('/', '\/', $this->mapsHost().'/')], [rtrim($proxyBase, '/').'/', str_replace('/', '\/', rtrim($proxyBase, '/').'/')], $json);
    }

    /** Every key Amazon wrote into a response, removed, so the private key cannot reach a browser in any form. */
    private function withoutKey(string $body): string
    {
        $body = (string) preg_replace('/\?key=[^"&\s]*&/', '?', $body);
        $body = (string) preg_replace('/[?&]key=[^"&\s]*/', '', $body);
        $key = (string) $this->key();

        return $key === '' ? $body : str_replace([$key, rawurlencode($key)], '', $body);
    }

    private function contentType(Response $response, string $kind): string
    {
        return match ($kind) {
            'descriptor' => 'application/json',
            'glyph' => 'application/x-protobuf',
            'tile' => 'application/vnd.mapbox-vector-tile',
            'imagery' => str_starts_with((string) $response->header('Content-Type'), 'image/png') ? 'image/png' : 'image/jpeg',
            default => str_starts_with((string) $response->header('Content-Type'), 'image/png') ? 'image/png' : 'application/json',
        };
    }

    private function key(): ?string
    {
        return config('services.location.aws.api_key') ?: null;
    }

    private function region(): string
    {
        return (string) (config('services.location.aws.region') ?: 'us-east-1');
    }
}
