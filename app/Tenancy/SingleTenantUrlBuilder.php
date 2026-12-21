<?php

namespace App\Tenancy;

use App\Models\Tenant;

final class SingleTenantUrlBuilder implements TenantUrlBuilder
{
    public function host(Tenant $tenant): string
    {
        $url = (string) config('app.url');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $port = parse_url($url, PHP_URL_PORT);

        return $port ? "{$host}:{$port}" : $host;
    }
}
