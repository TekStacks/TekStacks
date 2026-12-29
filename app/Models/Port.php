<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A port someone described on a switch, firewall, server or array. Ports nobody
 * described have no row; the port map draws them from the equipment's port count.
 */
class Port extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'prt';

    public const KINDS = ['rj45' => 'RJ45', 'sfp' => 'SFP', 'sfp_plus' => 'SFP+', 'sfp28' => 'SFP28', 'qsfp' => 'QSFP', 'fc' => 'Fibre Channel', 'other' => 'Other'];

    /** Speeds offered when describing a port; any other text is accepted too. */
    public const SPEEDS = ['100M', '1G', '2.5G', '5G', '10G', '25G', '40G', '100G'];

    /** What a port of each type runs at unless someone says otherwise. */
    public const DEFAULT_SPEEDS = ['rj45' => '1G', 'sfp' => '1G', 'sfp_plus' => '10G', 'sfp28' => '25G', 'qsfp' => '40G'];

    public const POE = ['poe' => 'PoE', 'poe_plus' => 'PoE+', 'poe_bt' => 'PoE++', 'passive' => 'Passive PoE'];

    public const FIBER_KINDS = ['sfp', 'sfp_plus', 'sfp28', 'qsfp', 'fc'];

    public const TECHNOLOGIES = ['ethernet' => 'Ethernet', 'iscsi' => 'iSCSI', 'fibre_channel' => 'Fibre Channel', 'infiniband' => 'InfiniBand', 'sas' => 'SAS'];

    /** Access carries one VLAN untagged; trunk and hybrid carry a native VLAN untagged plus tagged ones. */
    public const MODES = ['access' => 'Access', 'trunk' => 'Trunk', 'hybrid' => 'Hybrid'];

    protected $fillable = ['number', 'name', 'kind', 'speed', 'poe', 'technology', 'is_uplink', 'mode', 'tagged_all', 'note'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'is_uplink' => 'boolean', 'tagged_all' => 'boolean'];
    }

    /** @return BelongsTo<Vlan, $this> The access VLAN, or a trunk's native VLAN. */
    public function nativeVlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class, 'native_vlan_id')->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return BelongsToMany<Vlan, $this> */
    public function taggedVlans(): BelongsToMany
    {
        return $this->belongsToMany(Vlan::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->orderBy('number');
    }

    /** @return BelongsTo<Lag, $this> */
    public function lag(): BelongsTo
    {
        return $this->belongsTo(Lag::class);
    }

    public function carriesTags(): bool
    {
        return in_array($this->mode, ['trunk', 'hybrid'], true);
    }

    /** "Access, VLAN 20 Voice" or "Trunk, native 1, tagged 10, 20", or null when nothing is recorded. */
    public function vlanSummary(): ?string
    {
        if (! $this->mode && ! $this->native_vlan_id) {
            return null;
        }
        if (! $this->carriesTags()) {
            return trim(($this->mode ? 'Access' : 'Untagged').($this->nativeVlan ? ', VLAN '.$this->nativeVlan->label() : ''));
        }
        $tagged = $this->tagged_all ? 'all' : $this->taggedVlans->pluck('number')->join(', ');

        return collect([self::MODES[$this->mode], $this->nativeVlan ? 'native '.$this->nativeVlan->number : null, $tagged !== '' ? 'tagged '.$tagged : null])->filter()->join(', ');
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** "Port 2", or "Port 2 · NIC 2" when it has a name. */
    public static function numbered(int $number, ?string $name): string
    {
        return 'Port '.$number.(filled($name) ? ' · '.$name : '');
    }

    /** What the port is called: its name, or its number. */
    public function label(): string
    {
        return $this->name ?: 'Port '.$this->number;
    }

    public function isFiber(): bool
    {
        return in_array($this->kind, self::FIBER_KINDS, true);
    }

    /** The speed recorded, or the usual one for its type. */
    public function effectiveSpeed(): ?string
    {
        return $this->speed ?: (self::DEFAULT_SPEEDS[$this->kind ?? 'rj45'] ?? null);
    }
}
