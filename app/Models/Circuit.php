<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A circuit: internet, MPLS, point to point, dark fiber or cellular, from a
 * provider, with an A end and a Z end. An internet or cellular circuit's Z end is the provider. A cellular circuit is
 * known by its line, IMEI and SIM rather than a circuit ID. Its published services are what its public addresses
 * front; a site with no internet of its own names the circuit it reaches the internet through.
 */
class Circuit extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cir';

    public const KINDS = ['internet' => 'Internet', 'mpls' => 'MPLS', 'p2p' => 'Point to point', 'dark_fiber' => 'Dark fiber', 'cellular' => 'Cellular', 'other' => 'Other'];

    /** Kinds whose Z end is the provider itself. */
    public const TO_PROVIDER = ['internet', 'cellular'];

    public const STATUSES = ['active' => 'Active', 'planned' => 'Planned', 'disconnected' => 'Disconnected'];

    protected $fillable = ['vendor_id', 'circuit_id', 'secondary_circuit_id', 'kind', 'speed', 'line_number', 'imei', 'sim_iccid', 'status',
        'a_location_id', 'a_asset_id', 'z_location_id', 'z_asset_id', 'subnet_id', 'upstream_circuit_id', 'support_phone', 'account_number',
        'billing_account_number', 'internal_account_number', 'monthly_cost', 'installed_on', 'notes'];

    protected function casts(): array
    {
        return ['monthly_cost' => 'decimal:2', 'installed_on' => 'date'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Subnet, $this> Its IP block: the subnet holding its public addresses. */
    public function subnet(): BelongsTo
    {
        return $this->belongsTo(Subnet::class);
    }

    /**
     * @return BelongsTo<Circuit, $this> The circuit this one reaches the internet through, such as a branch on a fiber
     *                                   ring.
     */
    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Circuit::class, 'upstream_circuit_id');
    }

    /** @return HasMany<Circuit, $this> The circuits that reach the internet through this one. */
    public function downstream(): HasMany
    {
        return $this->hasMany(Circuit::class, 'upstream_circuit_id');
    }

    /** @return HasMany<PublishedService, $this> */
    public function publishedServices(): HasMany
    {
        return $this->hasMany(PublishedService::class)->orderByRaw('external_address is null')->orderBy('external_address')->orderBy('name');
    }

    /** @return BelongsTo<Location, $this> */
    public function aLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'a_location_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function aAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'a_asset_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function zLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'z_location_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function zAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'z_asset_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'planned' => 'info',
            default => 'gray',
        };
    }

    /** "Comcast Internet 8471-22"; a cellular circuit by its line. */
    public function label(): string
    {
        return trim(implode(' ', array_filter([$this->vendor?->name, $this->kindLabel(), $this->circuit_id ?? $this->line_number])));
    }

    /** Where an end is: its location, or the provider for an internet circuit's empty far end. */
    public function endName(string $end): string
    {
        $location = $end === 'a' ? $this->aLocation : $this->zLocation;

        return $location?->name ?? ($end === 'z' && in_array($this->kind, self::TO_PROVIDER, true) ? ($this->vendor?->name ?? 'The provider') : 'Not recorded');
    }

    /** The support number: the circuit's own, or the provider's Support contact's. */
    public function supportPhone(): ?string
    {
        return $this->support_phone ?? $this->vendor?->supportPhone();
    }
}
