<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantResolver;
use Closure;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant from the host, or 404s. Registered on every tenant
 * route; central routes on the base domain never run it.
 *
 * @api
 */
class ResolveTenant
{
    public const SESSION_KEY = 'organization_id';

    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly Tenancy $tenancy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolver->resolve($request->getHost());

        // A company an import is still building is never served, whichever resolver is bound.
        abort_if($tenant === null || $tenant->staged(), 404);

        $this->tenancy->initialize($tenant);
        $this->applyChosenOrganization($request);

        // Stored in UTC, shown in the company's time zone.
        FilamentTimezone::set($tenant->timezone ?: 'UTC');

        return $next($request);
    }

    /**
     * The client picked in the switcher, kept in the session. Anything not
     * this tenant's (a stale id, a session carried over) falls back quietly
     * to the first organization, and so does everything when the tenant does
     * not manage clients.
     */
    private function applyChosenOrganization(Request $request): void
    {
        if (! $request->hasSession() || ! $this->tenancy->tenant()->managesClients()) {
            return;
        }

        $chosen = $request->session()->get(self::SESSION_KEY);

        // `all` names no client: the person goes to the one they last worked in, else the company's own.
        if ($chosen === 'all' && $request->user() !== null) {
            $chosen = ($request->user()->lastOrganization() ?? $this->tenancy->tenant()->defaultOrganization())->getKey();
            $request->session()->put(self::SESSION_KEY, $chosen);
        }

        if ($chosen !== null && ($organization = Organization::find($chosen))) {
            $this->tenancy->useOrganization($organization);
        }
    }
}
