<?php

namespace App\Admin;

use App\Models\Tenant;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantResolver;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

/**
 * The core's default: no platform admin side, so no admin route. The self-hoster is the platform admin, so its notices
 * go to the one company's Admins, the first company made (SingleTenantResolver), in that company so the bell and the
 * Inbox keep them. Only with the core's single company resolver: where a package serves many companies, a notice about
 * one (a held sign up) must never reach another's Admins, so nobody is told.
 */
final class NoAdminSide implements AdminSide
{
    public function routes(Closure $routes): void {}

    public function notify(Notification $notification): void
    {
        $tenant = Tenant::query()->orderBy('id')->first();
        if ($tenant === null || ! app(TenantResolver::class) instanceof SingleTenantResolver) {
            return;
        }

        app(Tenancy::class)->run($tenant, function () use ($tenant, $notification) {
            if (($admins = $tenant->admins()->get())->isNotEmpty()) {
                Notifications::send($admins, $notification);
            }
        });
    }
}
