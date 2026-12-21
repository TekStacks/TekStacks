<?php

namespace App\Http\Controllers\Auth;

use App\Auth\SignIn\SignInProvider;
use App\Auth\SignIn\SignInProviders;
use App\Http\Controllers\Auth\SignIn\SignInController as GatedSignIn;
use App\Http\Controllers\Auth\SignIn\SignInRoutes;
use App\Tenancy\Tenancy;
use Illuminate\View\View;

/** A company user's sign in on their company's host (the user lookup is tenant scoped). */
class SignInController extends GatedSignIn
{
    protected function guard(): string
    {
        return 'web';
    }

    protected function scope(): string
    {
        return 'web:'.app(Tenancy::class)->tenant()->getKey();
    }

    protected function routes(): SignInRoutes
    {
        return CompanySignInRoutes::get();
    }

    protected function view(): string
    {
        return 'auth.login';
    }

    /** With a sign in provider as the company's only way in, the sign in page offers only it. */
    public function create(): View
    {
        $only = $this->onlyWayIn();

        return $only ? view('auth.provider-only', ['provider' => $only]) : parent::create();
    }

    protected function closedMessage(): ?string
    {
        $only = $this->onlyWayIn();

        return $only ? "This company signs in with {$only->label()}." : null;
    }

    private function onlyWayIn(): ?SignInProvider
    {
        return app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant());
    }
}
