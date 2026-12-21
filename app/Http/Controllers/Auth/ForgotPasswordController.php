<?php

namespace App\Http\Controllers\Auth;

use App\Auth\SignIn\SignInProviders;
use App\Http\Responses\ResetLinkRequested;
use App\Mail\MailSwitch;
use App\Tenancy\Tenancy;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

/**
 * Forgot password's send, which takes its no-mail way while mail is off: no link is made or sent, and the
 * page names the reset command instead.
 */
class ForgotPasswordController
{
    public function __invoke(SendPasswordResetLinkRequest $request, PasswordResetLinkController $fortify): Responsable|RedirectResponse
    {
        if (MailSwitch::off()) {
            return redirect()->route('password.request');
        }

        return app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant()) ? new ResetLinkRequested : $fortify->store($request);
    }
}
