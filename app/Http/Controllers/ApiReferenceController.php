<?php

namespace App\Http\Controllers;

use App\Api\ApiHost;
use App\Api\Reference\InstalledEndpoints;
use App\Console\Commands\ApiReference;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API reference at api.tekstacks.com/docs: the files
 * `php artisan api:reference` built into resources/api-reference and committed, since production has no Scribe. Only
 * those files: anything else, or a path that climbs out, is a 404. Public, like any API's reference. An install without
 * a package leaves out the endpoints it does not have (InstalledEndpoints).
 */
class ApiReferenceController
{
    private const TYPES = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'png' => 'image/png', 'woff2' => 'font/woff2', 'json' => 'application/json', 'yaml' => 'application/yaml'];

    public function __invoke(Request $request, string $path = ''): Response
    {
        $root = realpath(base_path(ApiReference::OUTPUT));
        $file = realpath($root.'/'.($path === '' ? 'index.html' : $path));
        $extension = strtolower(pathinfo((string) $file, PATHINFO_EXTENSION));
        $type = self::TYPES[$extension] ?? null;
        abort_unless($root !== false && $file !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file) && $type !== null, 404);
        $headers = ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff'];

        if (! in_array($extension, ['html', 'json', 'yaml'], true)) {
            return response()->file($file, $headers);
        }

        // Built with the production host; served with this one, so the examples and Try it out reach the API of the
        // copy the reader is on (the demo's, a dev server's, or /api on one host).
        // JSON carries it escaped once (https:\/\/), and twice inside an example body.
        $escapings = ['/', '\\/', '\\\\\\/'];
        $content = str_replace(
            array_map(fn (string $slash) => str_replace('/', $slash, ApiReference::BASE_URL), $escapings),
            array_map(fn (string $slash) => str_replace('/', $slash, $request->getSchemeAndHttpHost().ApiHost::basePath()), $escapings),
            app(InstalledEndpoints::class)->serve($file),
        );

        if ($path === '') {
            // The page loads its styles and scripts relative to itself; at /docs, with no trailing slash (the web
            // server takes those off), a base keeps them under /docs/. Scribe's button carries an emoji; ours does not.
            $base = ApiHost::basePath().'/docs/';
            $content = str_replace('Try it out ⚡', 'Try it out', Str::replaceFirst('<head>', '<head><base href="'.$base.'">', $content));
        }

        return response($content, 200, $headers);
    }
}
