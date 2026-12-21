<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Singleton;

/**
 * The first answer wins: subdomains append their step at the end, and custom domains prepend theirs in front.
 *
 * @api
 */
#[Singleton]
final class TenantResolverChain implements TenantResolver
{
    /** @var list<TenantResolver> */
    private array $steps = [];

    public function prepend(TenantResolver $step): void
    {
        array_unshift($this->steps, $step);
    }

    public function append(TenantResolver $step): void
    {
        $this->steps[] = $step;
    }

    public function resolve(string $host): ?Tenant
    {
        foreach ($this->steps as $step) {
            if (($tenant = $step->resolve($host)) !== null) {
                return $tenant->staged() ? null : $tenant;
            }
        }

        return null;
    }
}
