<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rack face image of a catalog entry, front or rear, re-encoded and kept on the platform's own storage. A library
 * image is shown as it comes (reviewed where it was published); a company's upload is shown in racks only once three
 * companies verify it.
 */
class DeviceModelImage extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'dmi';

    public const FACES = ['front' => 'Front', 'rear' => 'Rear'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'removed_at' => 'datetime', 'width' => 'integer', 'height' => 'integer'];
    }

    /** @return BelongsTo<DeviceModel, $this> */
    public function deviceModel(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class);
    }

    /** The company that uploaded it, for site admins. @return BelongsTo<Tenant, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'added_by_company_id');
    }

    /**
     * Shown in racks and on the equipment page: the library's, or an upload three companies or a site admin verified,
     * unless a site admin removed it.
     */
    public function isShown(): bool
    {
        return $this->removed_at === null && ($this->source === 'library' || $this->verified_at !== null);
    }
}
