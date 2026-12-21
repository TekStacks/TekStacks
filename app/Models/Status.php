<?php

namespace App\Models;

use App\Assets\AssetStatus;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One of a tenant's equipment statuses: a name and a color, and optionally
 * one of the three roles the code acts on.
 */
class Status extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'sts';

    use Audited;
    use BelongsToTenant;

    public const ROLES = [
        'available' => 'New equipment and check in',
        'assigned' => 'Assigning',
        'disposed' => 'Disposal (final)',
    ];

    public const DEFAULTS = [
        ['name' => 'Available', 'color' => '#16a34a', 'role' => 'available'],
        ['name' => 'Assigned', 'color' => '#2563eb', 'role' => 'assigned'],
        ['name' => 'In repair', 'color' => '#d97706', 'role' => null],
        ['name' => 'Lost', 'color' => '#dc2626', 'role' => null],
        ['name' => 'Disposed', 'color' => '#6b7280', 'role' => 'disposed'],
    ];

    protected $table = 'asset_statuses';

    protected $fillable = ['name', 'color', 'sort'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Status $status) {
            if ($status->role !== null && $status->archived_at !== null) {
                throw new LogicException("{$status->name} is the status for ".self::ROLES[$status->role].' and cannot be archived.');
            }

            if (! preg_match('/^#[0-9a-f]{6}$/i', (string) $status->color)) {
                $status->color = '#6b7280';
            }
        });
    }

    /** The status that carries a role, for the current tenant. */
    public static function forRole(string $role): self
    {
        return static::where('role', $role)->firstOrFail();
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function behavior(): AssetStatus
    {
        return AssetStatus::fromRole($this->role);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'status_id');
    }
}
