<?php

namespace App\Http\Middleware;

use App\Http\TrustedProxies;
use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Laravel's proxy trust, with the list chosen per request (App\Http\TrustedProxies): the environment is not known yet
 * when bootstrap/app.php configures middleware.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        return TrustedProxies::all();
    }

    protected function headers()
    {
        return TrustedProxies::headers();
    }
}
