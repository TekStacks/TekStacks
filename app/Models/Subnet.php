<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Network\Cidr;
use App\Network\Placement;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * A subnet. Setting network normalizes it and keeps its packed range, which the overlap check and address containment
 * compare, and whether it is private.
 */
class Subnet extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'sub';

    protected $fillable = ['network', 'name', 'vlan_id', 'gateway', 'dns_servers', 'dhcp_start', 'dhcp_end', 'description'];

    protected $hidden = ['range_start', 'range_end'];

    protected function casts(): array
    {
        return ['is_private' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Subnet $subnet) {
            $cidr = Cidr::parse($subnet->network);
            $subnet->network = (string) $cidr;
            $subnet->forceFill(['version' => $cidr->version, 'prefix' => $cidr->prefix, 'range_start' => $cidr->start, 'range_end' => $cidr->end,
                'is_private' => $cidr->isPrivate()]);
        });
    }

    public function cidr(): Cidr
    {
        return Cidr::parse($this->network);
    }

    /** @return BelongsTo<Vlan, $this> */
    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }

    /** @return BelongsToMany<Location, $this> Its own locations, used only without a VLAN; none means every location. */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withoutGlobalScope(OrganizationScope::class)->orderBy('name');
    }

    /**
     * Where it is: its VLAN's locations while it has one, else its own. Empty means every location.
     *
     * @return Collection<int, Location>
     */
    public function effectiveLocations(): Collection
    {
        return collect($this->vlan_id ? ($this->vlan?->locations ?? []) : $this->locations)->values();
    }

    /**
     * Subnets at any of the locations, by their VLAN's locations or their own, counting those at every location; with
     * none given, every subnet.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $locationIds
     */
    public function scopeAtAnyOf(Builder $query, array $locationIds): void
    {
        if ($locationIds === []) {
            return;
        }
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $own) => $own->whereNull('subnets.vlan_id')->where(fn (Builder $w) => Placement::at($w, 'subnets.id', 'location_subnet', 'subnet_id', $locationIds)))
            ->orWhere(fn (Builder $onVlan) => $onVlan->whereNotNull('subnets.vlan_id')->where(fn (Builder $w) => Placement::at($w, 'subnets.vlan_id', 'location_vlan', 'vlan_id', $locationIds))));
    }

    /** @return HasOne<Circuit, $this> The circuit this subnet is the IP block of, when one names it. */
    public function circuit(): HasOne
    {
        return $this->hasOne(Circuit::class);
    }

    /** @return HasMany<IpAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(IpAddress::class)->orderBy('packed');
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
            : $query->where('subnets.organization_id', $location->organization_id)->atAnyOf([$location->getKey()]);
    }

    /**
     * The same network already recorded for the client at any of the locations, where none means every location.
     * Networks never partly overlap; one inside another is a subnet of a supernet, which is allowed.
     *
     * @param  list<int>  $locationIds
     */
    public static function overlapping(int $organizationId, Cidr $cidr, array $locationIds, ?self $except = null): ?self
    {
        return self::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
            ->where('version', $cidr->version)->atAnyOf($locationIds)
            ->where('range_start', $cidr->start)->where('prefix', $cidr->prefix)
            ->whereKeyNot($except?->getKey() ?? 0)->first();
    }

    /** The smallest of the client's subnets this one sits inside, at any location. */
    public function parent(): ?self
    {
        return self::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->organization_id)->where('version', $this->version)
            ->where('prefix', '<', $this->prefix)->where('range_start', '<=', $this->range_start)->where('range_end', '>=', $this->range_end)
            ->orderByDesc('prefix')->first();
    }

    /**
     * The subnets directly inside this one (not inside one of those), in address order.
     *
     * @return Collection<int, self>
     */
    public function children(): Collection
    {
        $inside = self::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->organization_id)->where('version', $this->version)
            ->where('prefix', '>', $this->prefix)->where('range_start', '>=', $this->range_start)->where('range_end', '<=', $this->range_end)
            ->with(['locations', 'vlan.locations'])->withCount('addresses')->orderBy('range_start')->orderBy('prefix')->get();
        $direct = collect();
        $reached = null;
        foreach ($inside as $subnet) {
            if ($reached === null || $subnet->range_start > $reached) {
                $direct->push($subnet);
                $reached = $subnet->range_end;
            }
        }

        return $direct;
    }

    /**
     * The space between this subnet's children, as networks someone could add. Empty without children.
     *
     * @return list<Cidr>
     */
    public function freeBlocks(int $limit = 32): array
    {
        $children = $this->children();
        if ($children->isEmpty()) {
            return [];
        }
        $free = [];
        $cursor = $this->range_start;
        foreach ($children as $child) {
            if ($child->range_start > $cursor) {
                $free = [...$free, ...Cidr::blocks($cursor, Cidr::decrease($child->range_start), $limit - count($free))];
            }
            if ($child->range_end === $this->range_end) {
                return $free;
            }
            $cursor = Cidr::increase($child->range_end);
        }

        return $cursor <= $this->range_end ? [...$free, ...Cidr::blocks($cursor, $this->range_end, $limit - count($free))] : $free;
    }

    /** @return HasMany<IpRange, $this> */
    public function ranges(): HasMany
    {
        return $this->hasMany(IpRange::class)->orderBy('start_packed');
    }

    /** "10.0.5.0/24 Office LAN" */
    public function label(): string
    {
        return $this->network.' '.$this->name;
    }

    /**
     * Addresses taken without a record: the gateway.
     *
     * @return array<string, true> packed
     */
    public function implicitlyUsed(): array
    {
        $used = [];
        if ($gateway = Cidr::pack((string) $this->gateway)) {
            $used[$gateway] = true;
        }

        return $used;
    }

    /** Whether a packed address falls inside the DHCP pool. */
    public function inDhcpPool(string $packed): bool
    {
        $start = Cidr::pack((string) $this->dhcp_start);
        $end = Cidr::pack((string) $this->dhcp_end);

        return $start !== null && $end !== null && strlen($packed) === strlen($start) && $packed >= $start && $packed <= $end;
    }

    /** @return list<string> The lowest free addresses, leaving out the gateway, the DHCP pool and recorded ones. */
    public function nextFree(int $limit = 5): array
    {
        $used = $this->implicitlyUsed() + $this->addresses()->pluck('packed')->mapWithKeys(fn ($p) => [$p => true])->all();

        return $this->cidr()->free($used, $limit, $this->inDhcpPool(...));
    }

    /** Recorded addresses as a share of the usable ones; null for a range too large for that to mean anything. */
    public function percentFull(): ?int
    {
        $hosts = $this->cidr()->hostCount();

        return $hosts > 1048576 ? null : (int) min(100, round($this->recordedCount() / max(1, $hosts) * 100));
    }

    /** "12 of 254 (5%)", or "12 recorded" for a range too large for a percentage. */
    public function fillLine(): string
    {
        $count = number_format($this->recordedCount());

        return $this->percentFull() === null ? $count.' recorded' : $count.' of '.number_format($this->cidr()->hostCount()).' ('.$this->percentFull().'%)';
    }

    private function recordedCount(): int
    {
        return (int) ($this->addresses_count ?? $this->addresses()->count());
    }
}
