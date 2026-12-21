<?php

namespace App\Billing;

use App\Auth\Actor;
use App\Features\FeatureKey;
use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * Brings what is switched on into line with the company's plan after a change made where the company could not be asked
 * first, such as the platform admin's company page. The core's default is the community edition,
 * where every feature is on and nothing follows a plan; the billing package binds its own.
 *
 * @api
 */
#[Bind(NoPlanFeatureSync::class)]
interface PlanFeatureSync
{
    /**
     * $actor null is the system.
     *
     * @return array{off: list<FeatureKey>, scheduled: list<FeatureKey>, cancelled: list<FeatureKey>} what was switched
     *                                                                                                off, and the deletions dated and cancelled
     */
    public function apply(?Actor $actor, Tenant $tenant): array;
}
