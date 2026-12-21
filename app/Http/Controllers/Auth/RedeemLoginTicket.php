<?php

namespace App\Http\Controllers\Auth;

use App\Auth\LoginBinding;
use App\Auth\LoginTicket;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Auth\SignIn\SignInRefused;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The tenant host's end of a LoginTicket. The user is looked up through the
 * tenant scope, so a ticket issued for another tenant's user finds nothing.
 */
class RedeemLoginTicket
{
    public function __invoke(Request $request, LoginTicket $tickets): RedirectResponse
    {
        $claim = $tickets->redeemWithMethod((string) $request->query('ticket'));
        $user = $claim ? User::find($claim['user']) : null;

        // A sign in provider's or a passkey sign in finishes only in the browser that started it; sign up starts on
        // another host, so its ticket is not bound.
        $bound = $claim && ($claim['method'] === SignInMethod::passkey() || $claim['method']->signInProvider() !== null);
        if ($bound && ! LoginBinding::matches($claim['bind'])) {
            return redirect()->route('login')->withErrors(['email' => 'That sign in was started in another browser. Sign in below.']);
        }
        if ($user === null || ! $user->isActive()) {
            return redirect()->route('login')->withErrors(['email' => 'That sign in link has expired. Sign in below.']);
        }

        // Sign up and passkey sign in hand off this way; neither needs a second step.
        try {
            app(SignInGate::class)->start($user, 'web', $claim['method']);
        } catch (SignInRefused $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->route('tenant.home');
    }
}
