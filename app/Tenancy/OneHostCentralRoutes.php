<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Support\Facades\Route;

final class OneHostCentralRoutes implements CentralRoutes
{
    public function app(Closure $routes): void
    {
        Route::group([], $routes);
    }

    public function auth(Closure $routes): void
    {
        Route::group([], $routes);
    }

    public function onOwnHosts(): bool
    {
        return false;
    }
}
