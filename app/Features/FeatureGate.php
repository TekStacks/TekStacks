<?php

namespace App\Features;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * The one place a company's features and limits are decided. `Tenant::hasFeature()` and `limit()` ask it, and through
 * them the `feature:` middleware, `api.allows` and `Authorize::to`. The core's default is the community edition: every
 * feature on, no limits. tekstacks.com binds the plan resolver in its service provider.
 */
#[Bind(CommunityFeatureGate::class)]
interface FeatureGate
{
    public function has(Tenant $tenant, FeatureKey $feature): bool;

    /** The limit in force for $feature. Null means unlimited. */
    public function limit(Tenant $tenant, FeatureKey $feature): ?int;

    /** Whether anything counted by the limit $feature may be added at all, before its number is checked. */
    public function allowsAdding(Tenant $tenant, FeatureKey $feature): bool;
}
