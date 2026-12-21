<?php

namespace App\Models;

use App\Assets\MakeIdentifiers;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\SharedOrTenantOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A make: Dell, HP, Lenovo, or one a tenant added. */
class Manufacturer extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'mfr';

    use Audited;
    use SharedOrTenantOwned;

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected $fillable = ['name'];

    /** @return array<string, string> */
    public function identifierFields(): array
    {
        return MakeIdentifiers::fields($this->key);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'manufacturer_id');
    }
}
