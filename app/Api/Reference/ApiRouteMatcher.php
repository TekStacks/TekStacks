<?php

namespace App\Api\Reference;

use App\Api\ApiHost;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Knuckles\Scribe\Matching\MatchedRoute;
use Knuckles\Scribe\Matching\RouteMatcherInterface;

/**
 * The routes the API reference documents: every v1 route where the API lives, on its own host or under /api on one
 * host, each under the address the API names it ('v1/me'), so the reference reads the same on both.
 */
final class ApiRouteMatcher implements RouteMatcherInterface
{
    /**
     * @param  array<int, array<string, mixed>>  $routeRules
     * @return array<int, MatchedRoute>
     */
    public function getRoutes(array $routeRules = []): array
    {
        $matched = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $uri = ApiHost::uriOf($route);
            if ($uri === null || ! str_starts_with($uri, 'v1/')) {
                continue;
            }
            $matched[] = new MatchedRoute($this->named($route, $uri));
        }

        return $matched;
    }

    /** A copy of the route at $uri, leaving the registered route as it is. */
    private function named(Route $route, string $uri): Route
    {
        return $route->uri() === $uri ? $route : (clone $route)->setUri($uri);
    }
}
