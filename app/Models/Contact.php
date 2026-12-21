<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person at a client, carrying the client's organization_id. vendor_id is history only: a vendor's people are
 * its VendorContact rows.
 */
class Contact extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cnt';

    protected $fillable = ['name', 'role', 'email', 'phone', 'mobile', 'notes', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact) {
            $contact->email = filled($contact->email) ? strtolower(trim($contact->email)) : null;
        });
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function ownerName(): ?string
    {
        return $this->vendor?->name ?? $this->organization?->name;
    }
}
