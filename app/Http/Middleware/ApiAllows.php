<?php

namespace App\Http\Middleware;

use App\Features\FeatureRegistry;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What an API route may reach: `api.allows:assets.view` or, for a list several stacks share, any of several
 * (`api.allows:assets.view|employees.view`), and optionally the plan feature (`api.allows:network.view,network`).
 * Refused, it says what is missing; never an empty list in its place.
 */
class ApiAllows
{
    public function handle(Request $request, Closure $next, string $permissions, ?string $feature = null): Response
    {
        $actor = AuthenticateApiToken::token($request);
        $anyOf = explode('|', $permissions);

        if (! collect($anyOf)->contains(fn (string $permission) => $actor->can($permission))) {
            return AuthenticateApiToken::lacks($request, ...$anyOf);
        }

        if ($feature !== null && ! app(Tenancy::class)->tenant()->hasFeature($key = app(FeatureRegistry::class)->from($feature))) {
            return AuthenticateApiToken::error(403, $key->label().' is not included in this company\'s plan.');
        }

        return $next($request);
    }
}
