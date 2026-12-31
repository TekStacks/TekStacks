<?php

namespace App\Tenancy\Concerns;

use App\Models\Organization;
use App\Tenancy\OrganizationOptional;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every model that belongs to one of a tenant's organizations. Brings the tenant boundary with it. A model that is
 * OrganizationOptional keeps an organization explicitly set to none.
 */
trait BelongsToOrganization
{
    use BelongsToTenant;

    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(static::organizationScope());

        static::creating(function (Model $model) {
            $tenancy = app(Tenancy::class);

            // Runs before the BelongsToTenant hook, so fill the tenant here too;
            // that hook still rejects a tenant other than the current one.
            if ($tenancy->initialized()) {
                $model->setAttribute('tenant_id', $model->getAttribute('tenant_id') ?? $tenancy->tenant()->getKey());
            }

            if ($model instanceof OrganizationOptional && array_key_exists('organization_id', $model->getAttributes()) && $model->getAttribute('organization_id') === null) {
                return;
            }

            if ($tenancy->initialized()) {
                if ($model->getAttribute('organization_id') === null && $tenancy->viewingAllOrganizations()) {
                    throw new LogicException('Choose a client before adding '.class_basename($model).'.');
                }

                $model->setAttribute('organization_id', $model->getAttribute('organization_id') ?? $tenancy->organization()->getKey());
            }

            $organization = Organization::withoutGlobalScope(TenantScope::class)->find($model->getAttribute('organization_id'));

            if ($organization === null || (int) $organization->tenant_id !== (int) $model->getAttribute('tenant_id')) {
                throw new LogicException('Creating '.$model::class.' in an organization of another tenant.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('organization_id')) {
                $organization = Organization::withoutGlobalScope(TenantScope::class)->find($model->getAttribute('organization_id'));

                if ($organization === null || (int) $organization->tenant_id !== (int) $model->getAttribute('tenant_id')) {
                    throw new LogicException($model::class.' cannot move to an organization of another tenant.');
                }
            }
        });
    }

    /** Which organizations' records a read finds. */
    protected static function organizationScope(): OrganizationScope
    {
        return new OrganizationScope;
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
