<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One seat of a license, held by an employee, a piece of equipment or a virtual machine. Reached through its license.
 */
class LicenseSeat extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'set';

    protected $fillable = ['employee_id', 'asset_id', 'virtual_machine_id', 'assigned_on', 'note'];

    protected function casts(): array
    {
        return ['assigned_on' => 'date'];
    }

    /** @return BelongsTo<License, $this> */
    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return BelongsTo<VirtualMachine, $this> */
    public function virtualMachine(): BelongsTo
    {
        return $this->belongsTo(VirtualMachine::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    public function holderName(): string
    {
        return $this->employee?->name ?? $this->asset?->displayName() ?? $this->virtualMachine?->name ?? 'Removed';
    }

    /** Held by someone who has left, so it can be reclaimed. */
    public function isReclaimable(): bool
    {
        return $this->employee !== null && ! $this->employee->account_enabled;
    }
}
