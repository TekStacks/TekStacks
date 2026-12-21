<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\SignIn\SecondStepController as GatedSecondStep;
use App\Http\Controllers\Auth\SignIn\SignInRoutes;

/** A company user's second step. */
class SecondStepController extends GatedSecondStep
{
    protected function guard(): string
    {
        return 'web';
    }

    protected function routes(): SignInRoutes
    {
        return CompanySignInRoutes::get();
    }
}
