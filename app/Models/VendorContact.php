<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One way to reach a vendor: its type, an optional name, any number of labeled
 * phone numbers and email addresses, and notes. Shared by every client, like the vendor.
 */
class VendorContact extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'vct';

    /** Fixed for every company; Other takes its own label. */
    public const TYPES = ['account_rep' => 'Account rep', 'support' => 'Support', 'billing' => 'Billing', 'sales' => 'Sales', 'after_hours' => 'After hours', 'other' => 'Other'];

    /** Labels offered for a number or an address; any other may be typed. */
    public const LABELS = ['Main', 'Mobile', 'Direct', 'Fax'];

    protected $fillable = ['type', 'label', 'name', 'phones', 'emails', 'notes', 'sort'];

    protected function casts(): array
    {
        return ['phones' => 'array', 'emails' => 'array'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** "Support", or an Other contact's own label. */
    public function typeLabel(): string
    {
        return $this->type === 'other' ? ($this->label ?: 'Other') : (self::TYPES[$this->type] ?? $this->type);
    }

    /** The first number, the main one when labeled so. */
    public function mainPhone(): ?string
    {
        $phones = collect($this->phones ?? []);

        return ($phones->first(fn (array $p) => strcasecmp((string) ($p['label'] ?? ''), 'Main') === 0) ?? $phones->first())['number'] ?? null;
    }

    /** The first address, the main one when labeled so. */
    public function mainEmail(): ?string
    {
        $emails = collect($this->emails ?? []);

        return ($emails->first(fn (array $e) => strcasecmp((string) ($e['label'] ?? ''), 'Main') === 0) ?? $emails->first())['address'] ?? null;
    }
}
