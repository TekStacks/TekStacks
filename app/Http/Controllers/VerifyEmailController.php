<?php

namespace App\Http\Controllers;

use App\Support\LinkToken;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\VerifyEmailResponse;

/**
 * The emailed verification link, which carries one opaque token instead of Fortify's id and
 * hash. The token must name the signed in user at their current address.
 */
class VerifyEmailController
{
    public function __invoke(Request $request, string $token)
    {
        $user = $request->user();
        $claim = LinkToken::read(LinkToken::VERIFY_EMAIL, $token);

        abort_unless($claim !== null && $claim['public_id'] === $user->public_id && $claim['email'] === strtolower($user->email), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return app(VerifyEmailResponse::class);
    }
}
