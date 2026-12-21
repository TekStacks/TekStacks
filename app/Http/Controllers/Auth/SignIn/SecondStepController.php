<?php

namespace App\Http\Controllers\Auth\SignIn;

use App\Auth\Passkeys;
use App\Auth\SignIn\SecondStep;
use App\Auth\SignIn\SecondStepFailed;
use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The one verify page for the second step, for one guard. */
abstract class SecondStepController
{
    abstract protected function guard(): string;

    abstract protected function routes(): SignInRoutes;

    public function show(SignInGate $gate): View|RedirectResponse
    {
        $pending = $gate->pending($this->guard());

        if ($pending === null) {
            return redirect()->route($this->routes()->login);
        }

        return view('auth.second-step', ['pending' => $pending, 'sentTo' => $gate->codeSentTo($pending), 'routes' => $this->routes()]);
    }

    public function store(Request $request, SignInGate $gate): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:64']]);

        if ($gate->pending($this->guard()) === null) {
            return redirect()->route($this->routes()->login)->withErrors(['email' => 'Your sign in has expired. Please sign in again.']);
        }

        try {
            $gate->verify($request->input('code'));
        } catch (SecondStepFailed $e) {
            return redirect()->route($this->routes()->verify)->withErrors(['code' => $e->getMessage()]);
        } catch (SignInRefused $e) {
            return redirect()->route($this->routes()->login)->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->intended(route($this->routes()->home));
    }

    /** @return JsonResponse Options for the signed in account's own passkeys, for the passkey second step. */
    public function passkeyOptions(SignInGate $gate, Passkeys $passkeys): JsonResponse
    {
        $pending = $gate->pending($this->guard());
        abort_if($pending === null || $pending->step !== SecondStep::Passkey, 404);

        return response()->json(['options' => $passkeys->assertionOptions($gate->accountFor($pending), $this->guard())]);
    }

    public function passkey(Request $request, SignInGate $gate): JsonResponse
    {
        $credential = $request->input('credential');
        try {
            $gate->verifyPasskey(is_array($credential) ? $credential : []);
        } catch (SecondStepFailed $e) {
            return response()->json(['errors' => ['credential' => [$e->getMessage()]]], 422);
        } catch (SignInRefused $e) {
            return response()->json(['redirect' => route($this->routes()->login)]);
        }

        return response()->json(['redirect' => redirect()->intended(route($this->routes()->home))->getTargetUrl()]);
    }

    public function resend(SignInGate $gate): RedirectResponse
    {
        if ($gate->pending($this->guard()) === null) {
            return redirect()->route($this->routes()->login)->withErrors(['email' => 'Your sign in has expired. Please sign in again.']);
        }

        try {
            $gate->resend();
        } catch (SecondStepFailed $e) {
            return redirect()->route($this->routes()->verify)->withErrors(['code' => $e->getMessage()]);
        } catch (SignInRefused $e) {
            return redirect()->route($this->routes()->login)->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->route($this->routes()->verify)->with('status', 'We sent you a new code.');
    }
}
