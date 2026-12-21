<?php

namespace App\Billing;

use App\Models\Tenant;
use Illuminate\Support\Collection;

/** The community edition's PlanCatalog: no plans, so no company is on one. */
final class NoPlans implements PlanCatalog
{
    public function plans(): Collection
    {
        return collect();
    }

    public function onSale(): Collection
    {
        return collect();
    }

    public function current(Tenant $tenant): ?CatalogPlan
    {
        return null;
    }

    public function keyOf(string $publicId): ?int
    {
        return null;
    }
}
