<?php

namespace App\Tenancy;

use App\Models\Tenant;

final class SingleTenantResolver implements TenantResolver
{
    public function resolve(string $host): ?Tenant
    {
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($appHost === '' || strtolower(rtrim($host, '.')) !== $appHost) {
            return null;
        }

        return Tenant::query()->whereNull('staged_at')->orderBy('id')->first();
    }
}
