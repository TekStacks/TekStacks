<?php

namespace App\Api;

use App\Tenancy\CentralRoutes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;

/**
 * Where the API lives. With central hosts, its own: `api.` plus the base domain unless
 * APP_API_DOMAIN names another. On one host, under /api on the company's host, so its catch all 404 and its /docs
 * reference never cover the company's own pages.
 */
final class ApiHost
{
    public const ONE_HOST_PREFIX = 'api';

    public static function name(): string
    {
        return (string) config('tenancy.api_domain');
    }

    /** The API's address for $path ('/v1/me', '/docs'). */
    public static function url(string $path = ''): string
    {
        return self::onOwnHost()
            ? 'https://'.self::name().$path
            : rtrim((string) config('app.url'), '/').'/'.self::ONE_HOST_PREFIX.$path;
    }

    /** The path the API's routes start under: '' on its own host, '/api' on one host. */
    public static function basePath(): string
    {
        return self::onOwnHost() ? '' : '/'.self::ONE_HOST_PREFIX;
    }

    /** The route's address as the API names it ('v1/me', 'docs/{path?}'), or null when the route is not the API's. */
    public static function uriOf(RegisteredRoute $route): ?string
    {
        if (self::onOwnHost()) {
            return $route->getDomain() === self::name() ? $route->uri() : null;
        }

        return $route->getDomain() === null && str_starts_with($route->uri(), self::ONE_HOST_PREFIX.'/')
            ? substr($route->uri(), strlen(self::ONE_HOST_PREFIX) + 1)
            : null;
    }

    public static function is(Request $request): bool
    {
        return self::onOwnHost()
            ? strtolower($request->getHost()) === strtolower(self::name())
            : $request->is(self::ONE_HOST_PREFIX, self::ONE_HOST_PREFIX.'/*');
    }

    /** Registers the API's routes where it lives. */
    public static function routes(Closure $routes): void
    {
        self::onOwnHost()
            ? Route::domain(self::name())->group($routes)
            : Route::prefix(self::ONE_HOST_PREFIX)->group($routes);
    }

    private static function onOwnHost(): bool
    {
        return app(CentralRoutes::class)->onOwnHosts();
    }
}
