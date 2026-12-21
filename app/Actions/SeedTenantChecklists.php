<?php

namespace App\Actions;

use App\Models\ChecklistTemplate;
use App\Models\Tenant;
use App\Tenancy\Tenancy;

/** Gives a new tenant the default checklist templates, which it can then edit, extend or archive. */
class SeedTenantChecklists
{
    public function __invoke(Tenant $tenant): void
    {
        app(Tenancy::class)->run($tenant, function () {
            foreach (ChecklistTemplate::DEFAULTS as $sort => $default) {
                ChecklistTemplate::create([...$default, 'sort' => $sort]);
            }
        });
    }
}
