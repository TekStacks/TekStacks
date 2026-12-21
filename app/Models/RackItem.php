<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something in a rack that is not equipment: a shelf (which can hold equipment), a blanking panel, a cable manager. */
class RackItem extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'rki';

    public const KINDS = ['shelf' => 'Shelf', 'blank' => 'Blanking panel', 'cable_manager' => 'Cable manager', 'other' => 'Other'];

    protected $fillable = ['kind', 'label', 'notes'];

    protected function casts(): array
    {
        return ['rack_u' => 'integer', 'rack_units' => 'integer'];
    }

    /** @return BelongsTo<Rack, $this> */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    /** Equipment sitting on this shelf. @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'shelf_id')->withoutGlobalScope(OrganizationScope::class);
    }

    public function isShelf(): bool
    {
        return $this->kind === 'shelf';
    }

    /** "Shelf" or "Shelf: modems", the way it reads in a rack. */
    public function networkName(): string
    {
        $kind = self::KINDS[$this->kind] ?? 'Item';

        return filled($this->label) ? "{$kind}: {$this->label}" : $kind;
    }

    public function rackPosition(): string
    {
        $top = $this->rack_u + max(1, (int) $this->rack_units) - 1;

        return $top > $this->rack_u ? "U {$this->rack_u} to {$top}" : "U {$this->rack_u}";
    }
}
