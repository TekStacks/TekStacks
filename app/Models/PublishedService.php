<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a circuit publishes: a firewall's own address, a NAT to an internal host, a
 * VPN peer, with the ports it answers on. Addresses are text, so a VPN peer in nobody's tracked subnet is recorded as
 * plainly as a server; the equipment, when it is tracked, is linked.
 */
class PublishedService extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'pub';

    public const KINDS = ['nat' => 'NAT', 'direct' => 'Direct', 'vpn' => 'VPN', 'gateway' => 'Gateway'];

    protected $fillable = ['name', 'kind', 'external_address', 'internal_address', 'ports', 'asset_id', 'notes'];

    /** @return BelongsTo<Circuit, $this> */
    public function circuit(): BelongsTo
    {
        return $this->belongsTo(Circuit::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
