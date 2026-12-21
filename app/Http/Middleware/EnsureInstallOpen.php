<?php

namespace App\Http\Middleware;

use App\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The backstop on every install route: once the install is sealed they are not mounted, but a route cache built
 * while it was open still carries them, so each one asks for the seal itself and answers 404 once it is there.
 */
class EnsureInstallOpen
{
    public function __construct(private readonly InstallState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->state->sealed(), 404);

        return $next($request);
    }
}
