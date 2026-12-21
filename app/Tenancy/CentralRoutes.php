<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Container\Attributes\Bind;

/**
 * Where the routes every company shares are registered: provider webhooks, unsubscribe links, an identity provider's
 * return. The core's default is the one host, like any other route; a package that serves companies on hosts of their
 * own rebinds it to its central hosts.
 *
 * @api
 */
#[Bind(OneHostCentralRoutes::class)]
interface CentralRoutes
{
    public function app(Closure $routes): void;

    public function auth(Closure $routes): void;

    /**
     * Whether shared routes have hosts of their own, apart from the companies'. On one host they share the company's.
     */
    public function onOwnHosts(): bool;
}
