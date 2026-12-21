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
 * A virtual machine or virtual appliance: a record of its own,
 * never equipment, so never tagged, labeled, assigned, lent, racked, cabled, counted or disposed. It belongs to a
 * cluster, or to a standalone host, and may name the host it runs on now; a move to another host is in its history
 * through the audit log. Decommissioning keeps the record.
 */
class VirtualMachine extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'vm';

    public const KINDS = ['vm' => 'Virtual machine', 'appliance' => 'Virtual appliance'];

    /**
     * A recorded status, set by a person, never a power state: TekStacks does not watch the machine.
     * Inactive is kept but not in use: powered off on purpose, a cold standby, a template.
     */
    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive', 'decommissioned' => 'Decommissioned'];

    protected $fillable = ['kind', 'name', 'hostname', 'cluster_id', 'host_asset_id', 'status', 'os', 'os_version', 'vendor_id', 'vcpus', 'memory_gb',
        'disks', 'custom', 'notes'];

    protected $attributes = ['kind' => 'vm', 'status' => 'active'];

    protected function casts(): array
    {
        return ['vcpus' => 'integer', 'memory_gb' => 'decimal:2', 'custom' => 'array', 'decommissioned_at' => 'datetime'];
    }

    /** Everything not decommissioned. */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', 'decommissioned');
    }

    /** @return BelongsTo<Cluster, $this> */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<Asset, $this> The host it runs on now, or its standalone host. */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'host_asset_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<Vendor, $this> An appliance's vendor. */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<IpAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(IpAddress::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return HasMany<LicenseSeat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(LicenseSeat::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? (string) $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function statusColor(): string
    {
        // A plain badge: no green, which would read as a live power state.
        return $this->status === 'active' ? 'info' : 'gray';
    }

    public function isDecommissioned(): bool
    {
        return $this->status === 'decommissioned';
    }

    /** "Windows Server 2025", or an appliance's "FortiGate VM 7.4". */
    public function osLine(): ?string
    {
        return trim(implode(' ', array_filter([$this->os, $this->os_version]))) ?: null;
    }

    /** "16 GB", without trailing zeros. */
    public function memoryLine(): ?string
    {
        return $this->memory_gb === null ? null : self::gigabytes((float) $this->memory_gb);
    }

    /** "4 vCPU · 16 GB" */
    public function sizeLine(): ?string
    {
        return implode(' · ', array_filter([$this->vcpus ? $this->vcpus.' vCPU' : null, $this->memoryLine()])) ?: null;
    }

    /** Where it lives: "Main cluster on ESX-01", "Main cluster", "ESX-01". */
    public function placeLine(): string
    {
        $host = $this->host?->networkName();

        return match (true) {
            $this->cluster !== null && $host !== null => $this->cluster->name.' on '.$host,
            $this->cluster !== null => $this->cluster->name,
            $host !== null => $host,
            default => 'Not placed',
        };
    }

    public static function gigabytes(float $gb): string
    {
        return rtrim(rtrim(number_format($gb, 2, '.', ''), '0'), '.').' GB';
    }
}
