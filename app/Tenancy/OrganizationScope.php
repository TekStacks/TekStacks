<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A working filter inside a tenant, not the security boundary: TenantScope is. Reading across clients lifts it with
 * withoutGlobalScope(OrganizationScope::class) or Tenancy::useAllOrganizations(), which still leave the tenant boundary
 * in place. With $companysOwn the records of the company's own organization stay in view inside a client, beside that
 * client's, for a person but not for an API token; any other client's never are.
 */
class OrganizationScope implements Scope
{
    public function __construct(private readonly bool $companysOwn = false) {}

    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);

        if ($tenancy->initialized() && ! $tenancy->viewingAllOrganizations()) {
            $builder->whereIn($model->qualifyColumn('organization_id'), array_unique([
                $tenancy->organization()->getKey(),
                ...($this->companysOwn && $tenancy->readsCompanysOwn() ? [$tenancy->ownOrganization()->getKey()] : []),
            ]));
        }
    }
}
