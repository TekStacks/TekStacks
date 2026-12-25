<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's own MaxMind GeoLite2 account for IP lookup's location. The license key is stored encrypted and is never
 * shown, exported or logged; it is sent only to MaxMind.
 */
class GeoLiteKey extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'geo';

    protected $table = 'geolite_keys';

    protected $fillable = ['account_id', 'license_key'];

    protected $hidden = ['license_key'];

    protected function casts(): array
    {
        return ['license_key' => 'encrypted'];
    }
}
