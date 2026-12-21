<?php

namespace App\Http\Controllers\Maps;

use App\Maps\MapProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The street map's style, sprites, glyphs and tiles, fetched from the map provider (Amazon Location, with its private key) for people signed
 * in. Only those four kinds of path pass; anything else is a 404 and never
 * reaches Amazon. Answers carry long cache headers and no cookies, so Cloudflare can keep them.
 */
class MapProxyController
{
    public function __invoke(Request $request, MapProvider $maps, string $path): Response
    {
        abort_if($maps->proxyKind($path) === null, 404);

        $answer = $maps->proxy($path, $request->query('color-scheme'), $request->getSchemeAndHttpHost().'/maps');

        return response($answer['body'], $answer['status'], [
            'Content-Type' => $answer['type'],
            'Cache-Control' => $answer['status'] === 200 ? 'public, max-age=86400, s-maxage=604800' : 'no-store',
        ]);
    }
}
