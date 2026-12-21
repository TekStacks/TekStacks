<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * Which company a request host names. `ResolveTenant` and sign in on app. ask it and nothing else.
 *
 * @api
 */
#[Bind(SingleTenantResolver::class)]
interface TenantResolver
{
    public function resolve(string $host): ?Tenant;
}
