<?php

namespace App\Http\Middleware;

use App\Audit\Audit;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A second check behind the tenant scoped user lookup: a signed in user who
 * is not this host's tenant's, or who has been deactivated, is signed out.
 *
 * @api
 */
class EnsureUserBelongsToTenant
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ((int) $user->tenant_id !== (int) $this->tenancy->tenant()->getKey() || ! $user->isActive())) {
            // This company's log names its own deactivated user, and nothing about another company's.
            $ownUser = (int) $user->tenant_id === (int) $this->tenancy->tenant()->getKey();
            Audit::record('auth', 'session_refused', properties: $ownUser
                ? ['user' => $user->name, 'reason' => 'deactivated']
                : ['reason' => 'signed in to another company']);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
