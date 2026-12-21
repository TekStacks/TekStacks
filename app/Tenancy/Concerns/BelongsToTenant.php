<?php

namespace App\Tenancy\Concerns;

use App\Models\Tenant;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Reads are limited to the current tenant, creates take it, and a row can never move between tenants. */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $tenancy = app(Tenancy::class);

            if (! $tenancy->initialized()) {
                // Outside a request, such as sign up or a seeder, the tenant must be explicit.
                if ($model->getAttribute('tenant_id') === null) {
                    throw new LogicException('Creating '.$model::class.' with no tenant set.');
                }

                return;
            }

            $current = $tenancy->tenant()->getKey();
            $given = $model->getAttribute('tenant_id');

            if ($given !== null && (int) $given !== (int) $current) {
                throw new LogicException('Creating '.$model::class.' for another tenant.');
            }

            $model->setAttribute('tenant_id', $current);
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw new LogicException($model::class.' cannot move to another tenant.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
