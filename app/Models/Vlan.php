<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Network\Placement;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** A VLAN. Its number is unique per location; no locations means it is at every location. */
class Vlan extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'vln';

    protected $fillable = ['number', 'name', 'description'];

    protected function casts(): array
    {
        return ['number' => 'integer'];
    }

    /** @return BelongsToMany<Location, $this> None means every location. */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withoutGlobalScope(OrganizationScope::class)->orderBy('name');
    }

    /**
     * VLANs at any of the locations, counting those at every location; with none given, every VLAN.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $locationIds
     */
    public function scopeAtAnyOf(Builder $query, array $locationIds): void
    {
        Placement::at($query, 'vlans.id', 'location_vlan', 'vlan_id', $locationIds);
    }

    /**
     * The location's client's records at it, counting those at every location; none for no location.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAtLocation(Builder $query, ?Location $location): void
    {
        $location === null
            ? $query->whereRaw('1 = 0')
            : $query->where('vlans.organization_id', $location->organization_id)->atAnyOf([$location->getKey()]);
    }

    /** @return HasMany<Subnet, $this> */
    public function subnets(): HasMany
    {
        return $this->hasMany(Subnet::class);
    }

    /** @return HasMany<Port, $this> Ports carrying it untagged: access ports on it, and trunks with it as native. */
    public function untaggedPorts(): HasMany
    {
        return $this->hasMany(Port::class, 'native_vlan_id');
    }

    /** @return BelongsToMany<Port, $this> */
    public function taggedPorts(): BelongsToMany
    {
        return $this->belongsToMany(Port::class);
    }

    /**
     * Every port carrying it, untagged or tagged, with its device. Trunks set to tag every VLAN count too
     * when their device belongs to the same client.
     *
     * @return Collection<int, Port>
     */
    public function carriedBy(): Collection
    {
        $all = Port::where('tagged_all', true)->whereIn('mode', ['trunk', 'hybrid'])
            ->whereHas('asset', fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('organization_id', $this->organization_id))->get();

        return $this->untaggedPorts()->get()->concat($this->taggedPorts()->get())->concat($all)
            ->unique('id')->load('asset')->filter(fn (Port $p) => $p->asset !== null)
            ->sortBy(fn (Port $p) => [$p->asset->networkName(), $p->number])->values();
    }

    /** "20 Voice" */
    public function label(): string
    {
        return $this->number.' '.$this->name;
    }

    /**
     * Whether another of the client's VLANs uses the number at any of the locations (or anywhere, for none).
     *
     * @param  list<int>  $locationIds
     */
    public static function numberTaken(int $organizationId, int $number, array $locationIds, ?self $except = null): bool
    {
        return self::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
            ->where('number', $number)->atAnyOf($locationIds)->whereKeyNot($except?->getKey() ?? 0)->exists();
    }
}
