<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One purchase and the warranty that came with it, covering any number of
 * items. While an item is covered, this is the authority for its purchase
 * date, order number and warranty end, written onto the item when either
 * side is saved.
 */
class WarrantyContract extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'wct';

    use Audited;
    use BelongsToOrganization;

    protected $fillable = [
        'vendor_id', 'name', 'order_number', 'contract_number', 'coverage', 'purchased_at', 'starts_at', 'ends_at', 'cost', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (WarrantyContract $contract) {
            if ($contract->wasChanged(['purchased_at', 'order_number', 'ends_at']) || $contract->wasRecentlyCreated) {
                // Model saves, not a query, so each item's change is audited.
                // Disposed equipment is final and keeps what it had.
                $contract->assets()->active()->get()->each(fn (Asset $asset) => $asset->save());
            }
        });
    }

    /** The fields this contract decides on every item it covers. */
    public function decidedFields(): array
    {
        return [
            'purchased_at' => $this->purchased_at,
            'order_number' => $this->order_number,
            'warranty_expires_at' => $this->ends_at,
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class)->withoutGlobalScope(OrganizationScope::class);
    }

    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }
}
