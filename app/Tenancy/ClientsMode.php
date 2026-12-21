<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * Whether a company manages clients (MSP mode). `Tenant::managesClients()` asks it, and Settings asks it whether to
 * offer the Clients option. The core keeps one organization per company, so its default manages none.
 *
 * @api
 */
#[Bind(NoClients::class)]
interface ClientsMode
{
    /** Whether the company may switch clients mode on, so Settings offers it. */
    public function offered(Tenant $tenant): bool;

    /** Whether the company manages clients now. */
    public function on(Tenant $tenant): bool;
}
