<?php

namespace App\Billing;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Support\Collection;

/**
 * The plans as the core and the packages read them: the marketing site's pricing, a company's sign in
 * settings and the platform admin's companies, which never name the billing package's plan models. Plain data, never
 * a model. The core's default is the community edition: no plans, so no company is on one. The billing
 * package binds the plans a platform admin set up.
 *
 * @api
 */
#[Bind(NoPlans::class)]
interface PlanCatalog
{
    /** @return Collection<int, CatalogPlan> every plan, retired ones included, in the admin's order */
    public function plans(): Collection;

    /**
     * The plans a public page may show: active and public, in the admin's order. plans() gives hidden and retired ones
     * too, so anything a stranger can read reads this instead.
     *
     * @return Collection<int, CatalogPlan>
     */
    public function onSale(): Collection;

    /** The plan $tenant is on, or null when it is on none. */
    public function current(Tenant $tenant): ?CatalogPlan;

    /** The key a company stores for the plan with $publicId, or null when there is none. */
    public function keyOf(string $publicId): ?int;
}
