<?php

namespace App\Http\Middleware;

use App\Auth\SignIn\SignInGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a session whose stamped generation no longer matches the
 * account's. Bumping session_generation is how every session of an account
 * ends at once.
 */
class CheckSessionGeneration
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $account = Auth::guard($guard)->user();

        if ($account !== null && $request->session()->get(SignInGate::generationKey($guard)) !== (int) ($account->session_generation ?? 1)) {
            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->guest(route($guard === 'admin' ? 'admin.login' : 'login'))
                ->with('status', 'Your session is no longer valid, please sign in again.');
        }

        return $next($request);
    }
}
