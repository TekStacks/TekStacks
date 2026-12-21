<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * For lists every tenant shares and can add to (types, makes): the built in rows (tenant_id null) plus the current
 * tenant's own. With no tenant set, only the built in rows.
 */
class SharedOrTenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);
        $column = $model->qualifyColumn('tenant_id');

        $builder->where(fn (Builder $q) => $tenancy->initialized()
            ? $q->whereNull($column)->orWhere($column, $tenancy->tenant()->getKey())
            : $q->whereNull($column));
    }
}
