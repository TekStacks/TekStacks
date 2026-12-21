<?php

namespace App\Admin;

use Closure;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Notifications\Notification;

/**
 * The platform admin side, where TekStacks' staff work. The core has none, so its default, NoAdminSide, draws no admin
 * route and tells the company's Admins, since the self-hoster is the platform admin. The platform admin package binds
 * its own, which tells platform staff only, and a package with an admin page adds it from its service provider's
 * boot():
 *
 *     $this->app->make(AdminSide::class)->routes(fn () => Route::get('/widgets', Widgets::class)->name('widgets'));
 *
 * @api
 */
#[Bind(NoAdminSide::class)]
interface AdminSide
{
    /**
     * Registers routes on the admin host behind the staff sign in and passkey checks, named under `admin.`. Nothing
     * without an admin side.
     */
    public function routes(Closure $routes): void;

    /** Sends a notification to every platform admin; without an admin side, to every Admin of the one company. */
    public function notify(Notification $notification): void;
}
