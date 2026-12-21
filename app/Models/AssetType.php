<?php

namespace App\Models;

use App\Assets\TypeSpecs;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\SharedOrTenantOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetType extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'typ';

    use Audited;
    use SharedOrTenantOwned;

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected $fillable = ['name', 'sort'];

    /** @return array<string, string> */
    public function specFields(): array
    {
        return TypeSpecs::for($this->key);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'asset_type_id');
    }
}
