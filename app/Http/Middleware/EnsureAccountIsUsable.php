<?php

namespace App\Http\Middleware;

use App\Accounts\AccountState;
use App\Accounts\AccountStatus;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * A company with no plan cannot be used: pending ones
 * wait for whoever signed up to verify their email, which starts the trial; expired
 * ones go straight to Billing for whoever may choose a plan, and to a short
 * explanation for everyone else. A company held by sign up review sees only
 * that it is being reviewed. Signing out always works. The bound AccountStatus says which.
 *
 * @api
 */
class EnsureAccountIsUsable
{
    /**
     * Data export stays open while paused, so a company can take its records before the account is deleted. A
     * package's route that says itself why it refuses keeps open the same way, with this middleware as
     * `EnsureAccountIsUsable:paused`.
     */
    private const ALWAYS = ['logout', 'verification.*', 'billing', 'account.paused', 'livewire.*', 'settings.data-export', 'settings.data-export.download'];

    /** The parameter that keeps a route open while the company is paused or pending, though never while it is held. */
    public const OPEN_WHILE_PAUSED = 'paused';

    /** A company held by sign up review reaches only the page saying so. */
    private const WHILE_HELD = ['logout', 'verification.verify', 'account.review', 'livewire.*'];

    public function handle(Request $request, Closure $next, ?string $open = null): Response
    {
        $state = app(AccountStatus::class)->state(app(Tenancy::class)->tenant());

        if ($state === AccountState::Held) {
            return $request->routeIs(...self::WHILE_HELD) ? $next($request) : redirect()->route('account.review');
        }

        if ($open === self::OPEN_WHILE_PAUSED || $request->routeIs(...self::ALWAYS) || ! $state->locked()) {
            return $next($request);
        }

        if ($state === AccountState::Pending) {
            return redirect()->route('verification.notice');
        }

        // Billing is a package's page; without one, everyone gets the explanation.
        return Route::has('billing') && $request->user()?->can('billing.manage')
            ? redirect()->route('billing')
            : redirect()->route('account.paused');
    }
}
