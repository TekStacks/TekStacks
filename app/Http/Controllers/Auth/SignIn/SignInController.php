<?php

namespace App\Http\Controllers\Auth\SignIn;

use App\Auth\LoginTicket;
use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\SignIn\PasswordCredential;
use App\Auth\SignIn\PasswordRejected;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Auth\SignIn\SignInOutcome;
use App\Auth\SignIn\SignInProviders;
use App\Auth\SignIn\SignInRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Password sign in for one guard, through the sign in gate. Company users and
 * platform admins each extend it with their guard, throttle scope, pages and
 * routes.
 */
abstract class SignInController
{
    abstract protected function guard(): string;

    /** Separates throttle buckets: per guard, and per company for users. */
    abstract protected function scope(): string;

    abstract protected function routes(): SignInRoutes;

    abstract protected function view(): string;

    /** Why passwords and passkeys are closed here, or null when they are open. */
    protected function closedMessage(): ?string
    {
        return null;
    }

    public function create(): View
    {
        return view($this->view());
    }

    public function store(Request $request, PasswordCredential $password, SignInGate $gate): RedirectResponse
    {
        if ($closed = $this->closedMessage()) {
            return back()->withErrors(['email' => $closed]);
        }
        $request->validate(['email' => ['required', 'string', 'email'], 'password' => ['required', 'string']]);

        try {
            $account = $password->verify($this->guard(), $this->scope(), $request->input('email'), $request->input('password'), $request->ip());
            $outcome = $gate->start($account, $this->guard(), SignInMethod::password());
        } catch (PasswordRejected $e) {
            return back()->onlyInput('email')->withErrors(['email' => $e->getMessage()])->setStatusCode($e->throttled ? 429 : 302);
        } catch (SignInRefused $e) {
            return back()->onlyInput('email')->withErrors(['email' => $e->getMessage()]);
        }

        return $outcome === SignInOutcome::Completed
            ? redirect()->intended(route($this->routes()->home))
            : redirect()->route($this->routes()->verify);
    }

    /** Options for signing in with a passkey: any passkey the browser holds for this site. */
    public function passkeyOptions(Passkeys $passkeys): JsonResponse
    {
        abort_unless($passkeys->availableOn(request()->getHost()), 404);

        return response()->json(['options' => $passkeys->assertionOptions(null, $this->guard())]);
    }

    /**
     * Signs in with a passkey: no password and no second step. On a company host the
     * passkey's owner must be one of that company's users; anyone else's is "not recognized".
     */
    public function passkey(Request $request, Passkeys $passkeys, SignInGate $gate): JsonResponse
    {
        abort_unless($passkeys->availableOn($request->getHost()), 404);
        $credential = $request->input('credential');

        try {
            $passkey = $passkeys->verify(is_array($credential) ? $credential : [], null, $this->guard());
            $account = $passkey->user ?? throw new PasskeyRejected('That passkey was not recognized. It may have been removed from your account.');
            if ($account instanceof User && $only = app(SignInProviders::class)->onlyWayIn($account->tenant)) {
                throw new PasskeyRejected("This company signs in with {$only->label()}.");
            }
            // Back to a company's own domain: the passkey ran here, the session starts there.
            $to = $request->input('handoff') && $account instanceof User ? $account->tenant->handoffHost($request->input('handoff')) : null;
            if ($to !== null) {
                if (! $account->isActive()) {
                    throw new PasskeyRejected('That passkey was not recognized. It may have been removed from your account.');
                }
                $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

                $bind = $request->input('bind');
                if (! is_string($bind) || strlen($bind) !== 40) {
                    throw new PasskeyRejected('Start again from your company\'s sign in page.');
                }

                return response()->json(['redirect' => "{$scheme}://{$to}/login/ticket?ticket=".app(LoginTicket::class)->issue($account, SignInMethod::passkey(), $bind)]);
            }

            $gate->start($account, $this->guard(), SignInMethod::passkey());
        } catch (PasskeyRejected $e) {
            return response()->json(['errors' => ['credential' => [$e->getMessage()]]], 422);
        } catch (SignInRefused $e) {
            return response()->json(['errors' => ['credential' => [$e->getMessage()]]], 422);
        }

        return response()->json(['redirect' => redirect()->intended(route($this->routes()->home))->getTargetUrl()]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard($this->guard())->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($this->routes()->login);
    }
}
