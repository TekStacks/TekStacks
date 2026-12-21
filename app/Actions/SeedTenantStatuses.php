<?php

namespace App\Actions;

use App\Models\Status;
use App\Models\Tenant;
use App\Tenancy\Tenancy;

/** Gives a new tenant the default status list, which it can then rename, recolor and extend. */
class SeedTenantStatuses
{
    public function __invoke(Tenant $tenant): void
    {
        app(Tenancy::class)->run($tenant, function () {
            foreach (Status::DEFAULTS as $sort => $default) {
                $status = new Status(['name' => $default['name'], 'color' => $default['color'], 'sort' => $sort]);
                $status->role = $default['role'];
                $status->save();
            }
        });
    }
}
