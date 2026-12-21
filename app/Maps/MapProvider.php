<?php

namespace App\Maps;

use Illuminate\Http\Request;

/**
 * Street maps and geocoding: Amazon Location on tekstacks.com, OpenStreetMap or none on a self-hosted install, bound in
 * AppServiceProvider. With none, the circuit map is the schematic alone and locations are not geocoded.
 */
interface MapProvider
{
    /** Whether there is a street map and geocoding at all. */
    public function enabled(): bool;

    /**
     * The coordinates of an address, or null when nothing is found for it.
     *
     * @return array{0: float, 1: float}|null [latitude, longitude]
     */
    public function geocode(string $address): ?array;

    /** A public map page searching for an address, for a person to open, or null when there is none. */
    public function searchUrl(string $address): ?string;

    /** Whether the map proxy passes this path, and which kind it is. */
    public function proxyKind(string $path): ?string;

    /**
     * Fetches an allowed map path for the browser, its own links pointed back at $proxyBase.
     *
     * @return array{status: int, type: string, body: string}
     */
    public function proxy(string $path, ?string $colorScheme, string $proxyBase): array;

    /**
     * The street map's styles for the browser, each a MapLibre style URL or the style itself.
     *
     * @return array{styles: array<string, array{label: string, light: string|array<string, mixed>, dark: string|array<string, mixed>}>, defaultStyle: string, key: ?string, host: string}
     */
    public function browserConfig(Request $request): array;
}
