<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First in the web group: a response to a route named here leaves without the session, CSRF and visit cookies the rest
 * of the group adds, so a shared cache such as Cloudflare may keep it. The session itself still works; only the cookie
 * refresh is skipped on these answers. Marketing pages (CachedPage) leave the same way.
 */
class WithoutCookies
{
    public const ROUTES = ['maps.proxy'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->route()?->named(...self::ROUTES) || CachedPage::applies($request)) {
            foreach ($response->headers->getCookies() as $cookie) {
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        return $response;
    }
}
