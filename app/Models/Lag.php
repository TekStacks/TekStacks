<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A link aggregation group on one device: an LACP port channel or a static bond, such
 * as Po1 over a switch's two SFP+ uplinks or bond0 over a server's NICs.
 */
class Lag extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'lag';

    public const PROTOCOLS = ['lacp' => 'LACP', 'static' => 'Static'];

    protected $fillable = ['name', 'protocol', 'note'];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return HasMany<Port, $this> */
    public function ports(): HasMany
    {
        return $this->hasMany(Port::class)->orderBy('number');
    }
}
