<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * The host links, emails and labels use for a company. `Tenant::host()`, `url()` and `route()` ask it and nothing else.
 */
#[Bind(SingleTenantUrlBuilder::class)]
interface TenantUrlBuilder
{
    public function host(Tenant $tenant): string;
}
