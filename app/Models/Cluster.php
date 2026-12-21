<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cluster of hypervisor hosts: a VMware vSphere, Nutanix AHV, Proxmox VE,
 * Hyper-V or XCP-ng pool. Its hosts are servers (or storage) naming it; its virtual machines belong to it and move
 * between its hosts. A record of its own, never equipment. Archived, it is no longer offered.
 */
class Cluster extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cls';

    public const PLATFORMS = ['vsphere' => 'VMware vSphere', 'ahv' => 'Nutanix AHV', 'proxmox' => 'Proxmox VE', 'hyperv' => 'Microsoft Hyper-V',
        'xcpng' => 'XCP-ng', 'other' => 'Other'];

    protected $fillable = ['name', 'platform', 'location_id', 'management_url', 'notes'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return HasMany<Asset, $this> The servers and storage that are its hosts. */
    public function hosts(): HasMany
    {
        return $this->hasMany(Asset::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return HasMany<VirtualMachine, $this> */
    public function virtualMachines(): HasMany
    {
        return $this->hasMany(VirtualMachine::class)->withoutGlobalScope(OrganizationScope::class);
    }

    public function platformLabel(): string
    {
        return self::PLATFORMS[$this->platform] ?? (string) $this->platform;
    }

    /** A host's RAM as typed ("256 GB", "1.5 TB", "512GB"), in GB, or null when it does not read as an amount. */
    public static function ramGigabytes(?string $ram): ?float
    {
        if (! is_string($ram) || preg_match('/(\d+(?:[.,]\d+)?)\s*(TB|GB|TiB|GiB)\b/i', $ram, $m) !== 1) {
            return null;
        }
        $amount = (float) str_replace(',', '.', $m[1]);

        return str_starts_with(strtoupper($m[2]), 'T') ? $amount * 1024 : $amount;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
