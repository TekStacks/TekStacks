<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A public page Cloudflare may keep: public, an hour at the edge, five minutes in the browser. The page
 * carries no session or cookie (the route group drops the session; WithoutCookies strips the rest), and analytics, when
 * installed, counts the visit from the page's beacon instead. The marketing package's pages use it, and its purge
 * clears them on deploy and when a plan changes, so the hour only bounds how stale a page can be if a purge fails.
 */
class CachedPage
{
    public const EDGE_SECONDS = 3600;

    public const BROWSER_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::class, true);

        $response = $next($request);

        if ($response->getStatusCode() === 200) {
            $response->headers->set('Cache-Control', 'public, max-age='.self::BROWSER_SECONDS.', s-maxage='.self::EDGE_SECONDS);
        }

        return $response;
    }

    /** Whether this request is for a cached page; read before the route middleware runs, so from the route. */
    public static function applies(Request $request): bool
    {
        return in_array(self::class, $request->route()?->gatherMiddleware() ?? [], true);
    }
}
