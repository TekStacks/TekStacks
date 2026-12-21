<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Oidc\OidcAccounts;
use App\Auth\Oidc\OidcDebug;
use App\Auth\Oidc\OidcFlow;
use App\Auth\Oidc\OidcProvider;
use App\Auth\Oidc\OidcRefused;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Auth\SignIn\SignInOutcome;
use App\Auth\SignIn\SignInRefused;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class OidcController
{
    public function start(OidcFlow $flow): RedirectResponse
    {
        try {
            return redirect()->away($flow->begin(OidcFlow::SIGN_IN));
        } catch (OidcRefused $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }
    }

    public function link(OidcFlow $flow): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        try {
            return redirect()->away($flow->begin(OidcFlow::LINK, $user));
        } catch (OidcRefused $e) {
            return redirect()->route('security')->with('oidc_status', $e->getMessage());
        }
    }

    public function callback(OidcAccounts $accounts, SignInGate $gate, OidcDebug $debug): RedirectResponse
    {
        $current = auth()->user();
        try {
            $result = $accounts->complete($current instanceof User ? $current : null);
        } catch (OidcRefused $e) {
            $debug->record($e->getMessage(), $e->reason);

            return $current
                ? redirect()->route('security')->with('oidc_status', $e->getMessage())
                : redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }

        if ($result['purpose'] === OidcFlow::LINK) {
            $linked = 'Linked. You can sign in with your provider as well as your current ways.';
            $debug->record($linked);

            return redirect()->route('security')->with('oidc_status', $linked);
        }
        if ($current) {
            $debug->record('Already signed in.');

            return redirect()->route('tenant.home');
        }

        try {
            $outcome = $gate->start($result['user'], 'web', SignInMethod::provider(OidcProvider::KEY));
        } catch (SignInRefused $e) {
            $debug->record($e->getMessage(), 'sign_in_refused');

            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }
        $debug->record($outcome === SignInOutcome::Completed ? 'Signed in.' : 'Asked for the second step.');

        return redirect()->intended(route('tenant.home'));
    }
}
