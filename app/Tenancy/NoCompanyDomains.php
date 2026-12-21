<?php

namespace App\Tenancy;

use App\Models\Tenant;

final class NoCompanyDomains implements CompanyDomains
{
    public function serving(Tenant $tenant): array
    {
        return [];
    }

    public function primary(Tenant $tenant): ?string
    {
        return null;
    }

    public function subdomainHeld(Tenant $tenant): ?string
    {
        return null;
    }
}
