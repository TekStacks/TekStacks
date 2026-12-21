<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A copy of a network device's config. Configs hold secrets (type 7 passwords, SNMP
 * communities, VPN keys), so the text is encrypted like a vault secret, shown only to See secrets, and never logged.
 */
class DeviceConfig extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cfg';

    public const UPDATED_AT = null;

    /** The equipment types that have a config worth keeping. */
    public const TYPES = ['firewall', 'router', 'switch', 'access_point', 'console_server', 'network'];

    public const DEFAULT_COPIES = 10;

    protected $hidden = ['ciphertext'];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<Change, $this> */
    public function change(): BelongsTo
    {
        return $this->belongsTo(Change::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public static function keptFor(Tenant $tenant): int
    {
        return max(1, min(100, (int) ($tenant->settings['config_copies'] ?? self::DEFAULT_COPIES)));
    }
}
