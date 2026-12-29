<?php

namespace App\Models;

use App\Assets\MacAddress;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One MAC address on a piece of equipment, with an optional label (Wi-Fi, Ethernet, iDRAC) and optionally one of the
 * equipment's own ports. Stored as its 12 digits.
 */
class AssetMacAddress extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'mac';

    protected $fillable = ['address', 'label'];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<Port, $this> */
    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }

    /** The address as `AA:BB:CC:DD:EE:FF`. */
    public function formatted(): string
    {
        return MacAddress::format($this->address);
    }
}
