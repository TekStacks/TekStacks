<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * With no tenant set, a query returns nothing: code that forgot to set a tenant sees an empty result rather than every
 * tenant's rows. Platform code that needs every tenant removes the scope by name.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);
        $column = $model->qualifyColumn('tenant_id');

        $tenancy->initialized()
            ? $builder->where($column, $tenancy->tenant()->getKey())
            : $builder->whereRaw('0 = 1');
    }
}
