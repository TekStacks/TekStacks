<?php

namespace App\Features;

use App\Assets\AssetStatus;
use App\Models\Asset;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;

/** The self-hosted edition's limits: nothing limited and no seats to buy. */
final class CommunityLimits implements CompanyLimits
{
    public function canAddAsset(Tenant $tenant, int $adding = 1): bool
    {
        return true;
    }

    public function assertCanAddAsset(Tenant $tenant, string $field = 'asset'): void {}

    public function assetsInUse(Tenant $tenant): int
    {
        return Asset::withoutGlobalScope(OrganizationScope::class)->where('tenant_id', $tenant->getKey())
            ->where('status', '!=', AssetStatus::Disposed->value)->count();
    }

    public function usersInUse(Tenant $tenant): int
    {
        return User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->getKey())->whereNull('deactivated_at')->count();
    }

    public function canAddUser(Tenant $tenant): bool
    {
        return true;
    }

    public function assertCanAddUser(Tenant $tenant, string $field = 'email'): void {}

    public function seats(Tenant $tenant): ?int
    {
        return null;
    }

    public function seatsFull(Tenant $tenant): bool
    {
        return false;
    }

    public function addSeatsUrl(Tenant $tenant): ?string
    {
        return null;
    }

    public function seatsDecreasing(Tenant $tenant): ?array
    {
        return null;
    }

    public function storageBytes(Tenant $tenant): ?int
    {
        return null;
    }

    public function largestFileKb(Tenant $tenant): ?int
    {
        return null;
    }
}
