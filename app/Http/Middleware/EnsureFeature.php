<?php

namespace App\Http\Middleware;

use App\Features\FeatureRegistry;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A page that belongs to a plan feature: `feature:documentation`, or any key a package registers. Off the plan, the page is not there. */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $key = app(FeatureRegistry::class)->from($feature);
        abort_unless(app(Tenancy::class)->tenant()->hasFeature($key), 403, $key->label().' is not included in your plan.');

        return $next($request);
    }
}
