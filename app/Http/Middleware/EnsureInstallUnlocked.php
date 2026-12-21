<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Install\InstallGateController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every installer step past the token gate: only a browser session the right token unlocked reaches it. Any
 * other goes back to the gate, having done nothing.
 */
class EnsureInstallUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(InstallGateController::UNLOCKED) !== true) {
            return redirect('/install');
        }

        return $next($request);
    }
}
