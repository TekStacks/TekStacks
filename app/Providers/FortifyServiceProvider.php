<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\ResetLinkRequested;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fortify registers its routes on one domain. Ours live on every tenant host, so routes/web.php mounts its
        // controllers itself.
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, ResetLinkRequested::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, ResetLinkRequested::class);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));

        // The user query runs through the tenant scope, so only this host's tenant is searched. A user with no password
        // (a provider or directory only) and a deactivated user cannot sign in with a password.
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::where('email', Str::lower((string) $request->input('email')))->first();

            if ($user && $user->password && $user->isActive() && Hash::check((string) $request->input('password'), $user->password)) {
                return $user;
            }

            return null;
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->getHost().'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // Passkey sign in: options and attempts per address and host.
        RateLimiter::for('passkey-sign-in', fn (Request $request) => Limit::perMinute(20)->by($request->getHost().'|'.$request->ip()));

        // Forgot password: per address on this host, and per IP across addresses.
        RateLimiter::for('forgot-password', fn (Request $request) => [
            Limit::perMinute(3)->by(Str::lower((string) $request->input('email')).'|'.$request->getHost().'|'.$request->ip()),
            Limit::perHour(20)->by('forgot-password|'.$request->ip()),
        ]);

        // Fresh CSRF tokens for pages left open.
        RateLimiter::for('csrf-token', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // A phone hand off's page and posts, per address; photos are slower to take than to send.
        RateLimiter::for('hand-off', fn (Request $request) => Limit::perMinute(60)->by('hand-off|'.$request->ip()));
        RateLimiter::for('hand-off-photos', fn (Request $request) => Limit::perMinute(30)->by('hand-off-photos|'.$request->ip()));

        // Street map tiles through TekStacks, per person: a map panned and zoomed hard asks for a few hundred a minute.
        RateLimiter::for('map-tiles', fn (Request $request) => Limit::perMinute(1200)->by('map-tiles|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
