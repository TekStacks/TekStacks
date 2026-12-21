<?php

namespace App\Tenancy;

use App\Models\Tenant;

final class NoClients implements ClientsMode
{
    public function offered(Tenant $tenant): bool
    {
        return false;
    }

    public function on(Tenant $tenant): bool
    {
        return false;
    }
}
