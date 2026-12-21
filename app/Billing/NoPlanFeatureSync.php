<?php

namespace App\Billing;

use App\Auth\Actor;
use App\Models\Tenant;

/** The community edition's PlanFeatureSync: no plan switches anything off. */
final class NoPlanFeatureSync implements PlanFeatureSync
{
    public function apply(?Actor $actor, Tenant $tenant): array
    {
        return ['off' => [], 'scheduled' => [], 'cancelled' => []];
    }
}
