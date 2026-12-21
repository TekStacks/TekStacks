<?php

namespace App\Http\Middleware;

use App\Install\InstallPhase;
use App\Install\InstallWindow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the install is unsealed, the installer answers every request: with a token on disk every page goes to
 * the token gate at /install, and with none every page is the static page saying to run tekstacks:install, which needs
 * no session and no database. Every response then carries `Referrer-Policy: no-referrer`. On a live install it only
 * answers 404 under /install, whatever the method.
 *
 * Global and first after proxy trust, so it runs ahead of the session, the tenant lookup and SecurityHeaders, whose
 * referrer policy it overrides on the way out.
 */
class InstallGate
{
    public function __construct(private readonly InstallWindow $window) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->window->open()) {
            // The install routes are not mounted; without this a post there would meet the app's fallback route.
            abort_if($request->is('install', 'install/*'), 404);

            return $next($request);
        }

        $response = match (true) {
            $this->window->phase() === InstallPhase::Welcome => response()->view('install.welcome'),
            $request->is('install', 'install/*') => $next($request),
            default => redirect('/install'),
        };

        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
