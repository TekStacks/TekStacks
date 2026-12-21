<?php

namespace App\Http\Controllers\Auth\SignIn;

/** The route names one side of the sign in uses. */
final readonly class SignInRoutes
{
    public function __construct(
        public string $login,
        public string $verify,
        public string $resend,
        public string $home,
    ) {}
}
