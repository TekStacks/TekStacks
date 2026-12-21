<?php

namespace App\Features;

use App\Models\Tenant;

/** The self-hosted edition's gate: every feature on, nothing limited. */
final class CommunityFeatureGate implements FeatureGate
{
    public function has(Tenant $tenant, FeatureKey $feature): bool
    {
        return true;
    }

    public function limit(Tenant $tenant, FeatureKey $feature): ?int
    {
        return null;
    }

    public function allowsAdding(Tenant $tenant, FeatureKey $feature): bool
    {
        return true;
    }
}
