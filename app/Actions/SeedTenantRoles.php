<?php

namespace App\Actions;

use App\Auth\Permissions;
use App\Models\Role;
use App\Models\Tenant;

/**
 * Gives a new tenant the four built in roles. Roles carry the tenant's id
 * (laravel-permission teams), so no tenant can see or use another's.
 */
class SeedTenantRoles
{
    public function __invoke(Tenant $tenant): void
    {
        foreach (Permissions::roles() as $name => $permissions) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'tenant_id' => $tenant->getKey()])
                ->syncPermissions($permissions);
        }
    }
}
