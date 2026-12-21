<?php

namespace App\Maps;

use Illuminate\Http\Request;
use LogicException;

/** No map provider configured: no street map, no geocoding, and the map proxy passes nothing. */
class NoMapProvider implements MapProvider
{
    public function enabled(): bool
    {
        return false;
    }

    public function geocode(string $address): ?array
    {
        return null;
    }

    public function searchUrl(string $address): ?string
    {
        return null;
    }

    public function proxyKind(string $path): ?string
    {
        return null;
    }

    public function proxy(string $path, ?string $colorScheme, string $proxyBase): array
    {
        throw new LogicException('No map provider is configured.');
    }

    public function browserConfig(Request $request): array
    {
        throw new LogicException('No map provider is configured.');
    }
}
