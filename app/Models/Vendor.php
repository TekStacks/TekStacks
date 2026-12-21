<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Who equipment, contracts and services come from, and who takes equipment away (a recycler), with
 * how to reach them (its contacts) and custom field values. Belongs to the tenant, so an MSP sets up Dell or CDW once
 * for every client.
 */
class Vendor extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'ven';

    use Audited;
    use BelongsToTenant;

    protected $fillable = ['name', 'provides', 'account_number', 'website', 'address', 'notes', 'custom'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'custom' => 'array'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return HasMany<VendorContact, $this> How to reach them, in the order kept. */
    public function contacts(): HasMany
    {
        return $this->hasMany(VendorContact::class)->orderBy('sort')->orderBy('id');
    }

    /** Their support number: the first Support contact's main number. Reads loaded contacts when they are. */
    public function supportPhone(): ?string
    {
        return $this->contacts->where('type', 'support')->map(fn (VendorContact $c) => $c->mainPhone())->filter()->first();
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** @return HasMany<Asset, $this> Equipment disposed of through this vendor, such as a recycler. */
    public function disposedAssets(): HasMany
    {
        return $this->hasMany(Asset::class, 'disposal_vendor_id');
    }
}
