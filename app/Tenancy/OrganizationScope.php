<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A working filter inside a tenant, not the security boundary: TenantScope is. The all clients view lifts it with
 * withoutGlobalScope(OrganizationScope::class), which still leaves the tenant boundary in place, and so does choosing
 * All clients in the switcher.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);

        if ($tenancy->initialized() && ! $tenancy->viewingAllOrganizations()) {
            $builder->where($model->qualifyColumn('organization_id'), $tenancy->organization()->getKey());
        }
    }
}
