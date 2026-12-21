<?php

namespace App\Http\Controllers\Auth;

use App\Auth\SignIn\SignInProviders;
use App\Models\User;
use App\Support\LinkToken;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Actions\CompletePasswordReset;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Choose a new password from an emailed reset link. The link is one LinkToken: the person is read from it inside this
 * company, and the reset token it carries must still be that person's open one.
 */
class ResetPasswordController
{
    public function create(string $token): Response
    {
        $user = $this->person($token);

        return response()->view('auth.reset-password', ['token' => $token, 'user' => $user], $user ? 200 : 410);
    }

    public function store(Request $request, ResetsUserPasswords $reset, StatefulGuard $guard): RedirectResponse|Responsable
    {
        $request->validate(['token' => ['required', 'string'], 'password' => ['required', 'string']]);
        $token = (string) $request->input('token');
        $user = $this->person($token);
        if ($user === null) {
            return redirect()->route('password.reset', ['token' => $token]);
        }

        $reset->reset($user, $request->only('password', 'password_confirmation'));
        app(CompletePasswordReset::class)($guard, $user);
        Password::broker()->getRepository()->delete($user);

        return app(PasswordResetResponse::class, ['status' => Password::PASSWORD_RESET]);
    }

    /**
     * The person the link is for, when it is genuine, unexpired, its reset token is still their open one, they are
     * still active and their company still allows password sign in. Refusing an inactive person or a provider only
     * company deletes their reset token, so the link never works again.
     */
    private function person(string $token): ?User
    {
        $secret = LinkToken::read(LinkToken::RESET_PASSWORD, $token)['secret'] ?? null;
        $user = $secret === null ? null : LinkToken::user(LinkToken::RESET_PASSWORD, $token);
        if ($user === null) {
            return null;
        }
        if (! $user->isActive() || app(SignInProviders::class)->onlyWayIn($user->tenant) !== null) {
            Password::broker()->getRepository()->delete($user);

            return null;
        }

        return Password::broker()->getRepository()->exists($user, $secret) ? $user : null;
    }
}
