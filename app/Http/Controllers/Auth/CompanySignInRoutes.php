<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\SignIn\SignInRoutes;

final class CompanySignInRoutes
{
    public static function get(): SignInRoutes
    {
        return new SignInRoutes('login', 'login.verify', 'login.verify.resend', 'tenant.home');
    }
}
