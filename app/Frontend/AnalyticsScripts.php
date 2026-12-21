<?php

namespace App\Frontend;

/**
 * Analytics scripts packages load on every page, the public shared file and QR pages included. Each is served from a
 * route of the package's own and loaded as a module; a name with no route loads nothing. A package adds its route by
 * name from its service provider's boot():
 *
 *     $this->app->make(AnalyticsScripts::class)->add('visits.client');
 *
 * @api
 */
final class AnalyticsScripts
{
    /** @var list<string> */
    private array $routes = [];

    public function add(string $route): static
    {
        if (! in_array($route, $this->routes, true)) {
            $this->routes[] = $route;
        }

        return $this;
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->routes;
    }
}
