<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What powers a piece of equipment: a circuit, or a UPS or PDU outlet, on its A or B side. */
class PowerFeed extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'pwf';

    protected $fillable = ['power_circuit_id', 'source_asset_id', 'outlet', 'side'];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return BelongsTo<PowerCircuit, $this> */
    public function circuit(): BelongsTo
    {
        return $this->belongsTo(PowerCircuit::class, 'power_circuit_id')->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return BelongsTo<Asset, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'source_asset_id')->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    public function sourceName(): string
    {
        return ($this->source?->networkName() ?? $this->circuit?->name ?? 'Unknown').($this->outlet ? ', outlet '.$this->outlet : '').($this->side ? ' ('.$this->side.' side)' : '');
    }
}
