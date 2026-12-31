<?php

namespace App\Tenancy\Concerns;

use App\Models\Organization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\ReadOnlyInClient;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;

/**
 * For a model that belongs to an organization and whose records in the company's own organization are read, never
 * changed, while a person works in a client. Each write class calls assertWritableHere() before it writes one.
 */
trait ReadableInClients
{
    use BelongsToOrganization;

    protected static function organizationScope(): OrganizationScope
    {
        return new OrganizationScope(companysOwn: true);
    }

    /** Only the records of the organization being worked in, leaving out what a client reads from the company. */
    public function scopeOwnedHere(Builder $query): void
    {
        (new OrganizationScope)->apply($query, $this);
    }

    /** Only what a client reads from the company; none while working in the company itself. */
    public function scopeNotOwnedHere(Builder $query): void
    {
        $query->whereNotIn($this->getQualifiedKeyName(), static::query()->ownedHere()->select($this->getQualifiedKeyName()));
    }

    /** The records of the organization being worked in before those a client reads from the company. */
    public function scopeOwnedHereFirst(Builder $query): void
    {
        $query->orderByRaw($this->qualifyColumn('organization_id').' = ? desc', [app(Tenancy::class)->organization()->getKey()]);
    }

    /** The company's own organization, when the record is its own and is being read from inside a client; else null. */
    public function readFrom(): ?Organization
    {
        $tenancy = app(Tenancy::class);
        if (! $tenancy->initialized()) {
            return null;
        }
        $own = $tenancy->ownOrganization();

        return ! $tenancy->organization()->is($own) && (int) $this->getAttribute('organization_id') === (int) $own->getKey() ? $own : null;
    }

    /** @throws ReadOnlyInClient when the record is the company's own and a client is being worked in */
    public function assertWritableHere(): void
    {
        if (($owner = $this->readFrom()) !== null) {
            throw new ReadOnlyInClient($owner);
        }
    }
}
