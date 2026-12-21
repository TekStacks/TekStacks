<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** A product a client uses, with the licenses bought for it. */
class Software extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'sfw';

    public const CATEGORIES = ['productivity' => 'Productivity', 'security' => 'Security', 'design' => 'Design', 'accounting' => 'Accounting',
        'business' => 'Line of business', 'development' => 'Development', 'other' => 'Other'];

    protected $table = 'software';

    protected $fillable = ['name', 'publisher', 'category', 'notes'];

    /** @return HasMany<License, $this> */
    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    /** @return HasManyThrough<LicenseSeat, License, $this> */
    public function seats(): HasManyThrough
    {
        return $this->hasManyThrough(LicenseSeat::class, License::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
