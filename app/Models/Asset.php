<?php

namespace App\Models;

use App\Assets\AssetCondition;
use App\Assets\AssetStatus;
use App\Assets\Custody;
use App\Assets\DisposalMethod;
use App\Assets\TypeSpecs;
use App\Audit\Audited;
use App\Http\Resources\ActorResolver;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * A piece of equipment, owned by one of the tenant's organizations.
 */
class Asset extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'ast';

    /**
     * The built-in types that are network equipment. A Network device is one that fits none of the others.
     */
    public const NETWORK_TYPES = ['firewall', 'router', 'switch', 'access_point', 'server', 'storage', 'ups', 'pdu', 'patch_panel', 'console_server', 'network'];

    /**
     * Types drawn on a location's network diagram: what traffic passes through or stops at, not panels and power
     * strips.
     */
    public const DIAGRAM_TYPES = ['firewall', 'router', 'switch', 'access_point', 'server', 'storage', 'ups', 'console_server', 'network'];

    /** Types that power other equipment. */
    public const POWER_TYPES = ['ups', 'pdu'];

    /** The role placed equipment plays in the room, shown on the rack drawing by its short form. */
    public const RACK_ROLES = ['top_of_rack' => 'Top of rack', 'middle_of_row' => 'Middle of row', 'end_of_row' => 'End of row', 'core' => 'Core',
        'distribution' => 'Distribution', 'access' => 'Access', 'edge' => 'Edge', 'management' => 'Management'];

    public const RACK_ROLE_SHORT = ['top_of_rack' => 'ToR', 'middle_of_row' => 'MoR', 'end_of_row' => 'EoR', 'core' => 'Core',
        'distribution' => 'Dist', 'access' => 'Access', 'edge' => 'Edge', 'management' => 'Mgmt'];

    /** The rear side rails vertical 0U equipment hangs on. */
    public const RACK_SIDES = ['left' => 'Left side rail, rear', 'right' => 'Right side rail, rear'];

    use Audited;
    use BelongsToOrganization;

    /** @use HasFactory<AssetFactory> */
    use HasFactory;

    /** Matches the column default, so a new instance knows its status before a refresh. */
    protected $attributes = [
        'status' => 'in_stock',
    ];

    /**
     * Point the asset at the tenant's status for a role (available, assigned,
     * disposed). Used by custody and disposal, which act on roles, not names.
     */
    public function setStatusRole(AssetStatus $behavior): void
    {
        $this->status_id = Status::forRole($behavior->role())->getKey();
    }

    protected $fillable = [
        'organization_id', 'asset_type_id', 'manufacturer_id', 'model', 'name', 'serial_number', 'asset_tag',
        'status_id', 'condition', 'location_id', 'room_id', 'cluster_id', 'rack_units', 'rack_depth', 'department_id', 'is_loaner', 'purchased_at', 'end_of_life_on', 'purchase_price', 'vendor_id', 'warranty_contract_id', 'order_number',
        'warranty_expires_at', 'specs', 'identifiers', 'custom', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'condition' => AssetCondition::class,
            'is_loaner' => 'boolean',
            'purchased_at' => 'date',
            'end_of_life_on' => 'date',
            'warranty_expires_at' => 'date',
            'label_printed_at' => 'datetime',
            'purchase_price' => 'decimal:2',
            'specs' => 'array',
            'identifiers' => 'array',
            'custom' => 'array',
            'disposed_at' => 'datetime',
            'disposal_method' => DisposalMethod::class,
            'data_sanitized_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every asset is in exactly one open holding from the moment it exists.
        // The signed in user, or the API token making it (whose name goes in the note).
        static::created(fn (Asset $asset) => app(Custody::class)->open($asset, app(ActorResolver::class)->actor(request())));

        // Disposal is final. Once saved as disposed, nothing about the asset
        // changes again, and it is never deleted.
        static::updating(function (Asset $asset) {
            if ($asset->getOriginal('status') === AssetStatus::Disposed) {
                throw new LogicException('Disposed equipment cannot be changed.');
            }
        });
        static::deleting(function (Asset $asset) {
            // The stored status, not the in memory one, which a refused update
            // may have left changed.
            if ($asset->getOriginal('status') === AssetStatus::Disposed) {
                throw new LogicException('Disposed equipment is kept for its history.');
            }
        });

        static::saving(function (Asset $asset) {
            // The status column only ever holds the role of the chosen status,
            // so everything that acts on roles keeps working under any names.
            if ($asset->status_id === null) {
                $asset->setStatusRole(AssetStatus::InStock);
            } elseif ($asset->isDirty('status') && ! $asset->isDirty('status_id') && $asset->status->role() !== null) {
                // A role set directly moves the asset to the status carrying it.
                $asset->setStatusRole($asset->status);
            }

            if ($asset->isDirty('status_id') || ! $asset->exists) {
                $status = Status::whereKey($asset->status_id)->first()
                    ?? throw ValidationException::withMessages(['status_id' => 'Pick one of the listed statuses.']);
                $asset->status = $status->behavior();
                $asset->setRelation('statusLabel', $status);
            }

            // The type and make must be ones this tenant can see: built in or
            // its own. The scoped lookup finds nothing for another tenant's.
            if ($asset->isDirty('asset_type_id') && ! AssetType::whereKey($asset->asset_type_id)->exists()) {
                throw ValidationException::withMessages(['asset_type_id' => 'Pick one of the listed types.']);
            }

            if ($asset->isDirty('manufacturer_id') && $asset->manufacturer_id !== null && ! Manufacturer::whereKey($asset->manufacturer_id)->exists()) {
                throw ValidationException::withMessages(['manufacturer_id' => 'Pick one of the listed makes.']);
            }

            // A covered item takes its purchase date, order number and warranty
            // end from its contract, which must belong to the same client.
            if ($asset->warranty_contract_id) {
                $contract = WarrantyContract::withoutGlobalScope(OrganizationScope::class)->whereKey($asset->warranty_contract_id)->first();

                // Saving runs before creating, so a new asset may not have its
                // organization yet; it will get the current one.
                $organizationId = $asset->organization_id ?? app(Tenancy::class)->organization()->getKey();

                if ($contract === null || (int) $contract->organization_id !== (int) $organizationId) {
                    throw ValidationException::withMessages(['warranty_contract_id' => 'Pick one of this client\'s warranty contracts.']);
                }

                $asset->forceFill($contract->decidedFields());
            }

            if ($asset->vendor_id && $asset->isDirty('vendor_id') && ! Vendor::whereKey($asset->vendor_id)->exists()) {
                throw ValidationException::withMessages(['vendor_id' => 'Pick one of the listed vendors.']);
            }

            if ($asset->isDirty('asset_tag')) {
                $asset->asset_tag = filled($asset->asset_tag) ? trim($asset->asset_tag) : null;
            }

            if ($asset->isDirty('custom')) {
                // Any key that is a field of this tenant, archived or not: an
                // archived field's value is kept, never silently dropped.
                $known = AssetField::for('equipment')->pluck('key')->all();
                $unknown = array_diff(array_keys(array_filter($asset->custom ?? [], fn ($v) => $v !== null && $v !== '')), $known);

                if ($unknown !== []) {
                    throw ValidationException::withMessages(['custom' => 'Not a custom field here: '.implode(', ', $unknown).'.']);
                }
            }

            if ($asset->isDirty('identifiers') || $asset->isDirty('manufacturer_id')) {
                $allowed = array_keys(Manufacturer::whereKey($asset->manufacturer_id)->first()?->identifierFields() ?? []);
                $unknown = array_diff(array_keys(array_filter($asset->identifiers ?? [], filled(...))), $allowed);

                if ($unknown !== []) {
                    throw ValidationException::withMessages(['identifiers' => 'Not an identifier for this make: '.implode(', ', $unknown).'.']);
                }
            }

            if ($asset->isDirty('specs') || $asset->isDirty('asset_type_id')) {
                $allowed = array_keys($asset->type?->specFields() ?? []);
                $unknown = array_diff(array_keys(array_filter($asset->specs ?? [], filled(...))), $allowed);

                if ($unknown !== []) {
                    throw ValidationException::withMessages(['specs' => 'Not a field for this type: '.implode(', ', $unknown).'.']);
                }
            }
        });
    }

    /** @return HasOne<AssetCustody, $this> */
    public function currentCustody(): HasOne
    {
        return $this->hasOne(AssetCustody::class)->whereNull('ended_at')->latestOfMany('id');
    }

    /** @return HasMany<AssetCustody, $this> */
    public function custody(): HasMany
    {
        return $this->hasMany(AssetCustody::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> who recorded the drive wipe */
    public function sanitizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'data_sanitized_by_user_id')->withoutGlobalScope(TenantScope::class);
    }

    /** "wiped or destroyed on Oct 13, 2026 (NIST 800-88 purge) by Pat Lee", or null when no wipe is recorded. */
    public function wipeLine(): ?string
    {
        return $this->data_sanitized_at
            ? 'wiped or destroyed on '.$this->data_sanitized_at->local()->toFormattedDateString()
                .($this->data_sanitization_method ? ' ('.$this->data_sanitization_method.')' : '').($this->sanitizedBy ? ' by '.$this->sanitizedBy->name : '')
            : null;
    }

    /**
     * The tenant's named, colored status. `status` holds only its role.
     *
     * @return BelongsTo<Status, $this>
     */
    public function statusLabel(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<WarrantyContract, $this> */
    public function warrantyContract(): BelongsTo
    {
        return $this->belongsTo(WarrantyContract::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /**
     * The department of equipment nobody holds. Use departmentName() to show
     * one: held equipment belongs to its holder's department.
     *
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** The holder's department while someone holds it, otherwise its own. */
    public function departmentName(): ?string
    {
        $holder = $this->currentCustody?->employee;

        return $holder ? $holder->department?->name : $this->department?->name;
    }

    /**
     * Equipment in a department: held by someone in it, or held by nobody and
     * set to it. Plain subqueries, so it also works on the builder a table
     * filter hands over; the outer query keeps the tenant and client fence.
     */
    public function scopeInDepartment(Builder $query, int $departmentId): void
    {
        $held = DB::table('asset_custody')->select('asset_id')->whereNull('ended_at')->whereNotNull('employee_id');

        $query->whereIn('assets.id', (clone $held)
            ->whereIn('employee_id', DB::table('employees')->select('id')->where('department_id', $departmentId))
            ->union(DB::table('assets')->select('id')->where('department_id', $departmentId)->whereNotIn('id', $held)));
    }

    /** Lent out and past the day it was due back. */
    public function scopeOverdueLoans(Builder $query): void
    {
        $query->whereIn('assets.id', DB::table('asset_custody')->select('asset_id')
            ->whereNull('ended_at')->whereNotNull('employee_id')->where('due_back_on', '<', AssetCustody::today()));
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        // Follows a stored id, so it skips the client filter; the tenant fence stays.
        return $this->belongsTo(Location::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** The room at its location, the same records the network pages use. @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<AssetType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    /** The device library entry it was matched to, for the API's stub. @return BelongsTo<DeviceModel, $this> */
    public function deviceModel(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class);
    }

    /** @return BelongsTo<Manufacturer, $this> */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    /** Everything but disposed equipment. */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', AssetStatus::Disposed->value);
    }

    public function isDisposed(): bool
    {
        return $this->status === AssetStatus::Disposed;
    }

    /**
     * Its network role, which is its type: "switch", "ups"; "other" for a Network device; null when not network
     * equipment.
     */
    public function getNetworkRoleAttribute(): ?string
    {
        $key = $this->type?->key;

        return in_array($key, self::NETWORK_TYPES, true) ? ($key === 'network' ? 'other' : $key) : null;
    }

    public function networkRoleLabel(): ?string
    {
        return $this->network_role ? $this->type?->name : null;
    }

    /** @param  Builder<Asset>  $query  @param  list<string>  $keys  built-in type keys */
    public function scopeOfTypes(Builder $query, array $keys): void
    {
        $query->whereIn('asset_type_id', AssetType::whereNull('tenant_id')->whereIn('key', $keys)->select('id'));
    }

    /** "FW-1 fw01", for connections and diagrams. */
    public function networkName(): string
    {
        return trim(implode(' ', array_filter([$this->asset_tag, $this->name ?: $this->model]))) ?: 'Equipment';
    }

    /** @return HasMany<AssetMacAddress, $this> Its MAC addresses, oldest first. */
    public function macAddresses(): HasMany
    {
        return $this->hasMany(AssetMacAddress::class)->withoutGlobalScope(OrganizationScope::class)->orderBy('id');
    }

    /** @return HasMany<Port, $this> Ports someone described; the rest exist only as numbers up to port_count. */
    public function ports(): HasMany
    {
        return $this->hasMany(Port::class)->orderBy('number');
    }

    /** @return HasMany<Lag, $this> */
    public function lags(): HasMany
    {
        return $this->hasMany(Lag::class)->orderBy('name');
    }

    /** @return HasMany<PowerFeed, $this> What powers it. */
    public function powerFeeds(): HasMany
    {
        return $this->hasMany(PowerFeed::class)->orderBy('side');
    }

    /** @return HasMany<PowerFeed, $this> What a UPS or PDU powers. */
    public function poweredFeeds(): HasMany
    {
        return $this->hasMany(PowerFeed::class, 'source_asset_id');
    }

    /** @return BelongsTo<Rack, $this> */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    /** The shelf it sits on, when it is in a rack without being rack mount. @return BelongsTo<RackItem, $this> */
    public function shelf(): BelongsTo
    {
        return $this->belongsTo(RackItem::class, 'shelf_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** "U 4 to 5", "U 30, rear", "0U, left side rail, rear", or "on the shelf at U 10". */
    public function rackPosition(): ?string
    {
        if ($this->shelf_id) {
            return $this->shelf ? 'on the '.lcfirst($this->shelf->networkName()).' at '.$this->shelf->rackPosition() : null;
        }
        if ($this->rack_side) {
            return '0U, '.lcfirst(self::RACK_SIDES[$this->rack_side] ?? $this->rack_side);
        }
        if (! $this->rack_u) {
            return null;
        }
        $top = $this->rack_u + max(1, (int) $this->rack_units) - 1;

        return ($top > $this->rack_u ? "U {$this->rack_u} to {$top}" : "U {$this->rack_u}").($this->rack_face === 'rear' ? ', rear' : '');
    }

    /** @return BelongsTo<Cluster, $this> The cluster a host belongs to. */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return HasMany<VirtualMachine, $this> The virtual machines on it now, or on it as their standalone host. */
    public function virtualMachines(): HasMany
    {
        return $this->hasMany(VirtualMachine::class, 'host_asset_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** Its hypervisor's key, for a server or storage that has one. */
    public function hypervisor(): ?string
    {
        return in_array($this->type?->key, TypeSpecs::HOST_TYPES, true) && filled($this->specs['hypervisor'] ?? null) ? (string) $this->specs['hypervisor'] : null;
    }

    /** A server or storage with a hypervisor: it can hold virtual machines and join a cluster. */
    public function isHost(): bool
    {
        return $this->hypervisor() !== null;
    }

    /** @param  Builder<Asset>  $query  Servers and storage with a hypervisor set. */
    public function scopeHosts(Builder $query): void
    {
        $query->ofTypes(TypeSpecs::HOST_TYPES)->whereNotNull('specs->hypervisor')->where('specs->hypervisor', '!=', '');
    }

    /** "LT-0042 Dell Latitude 5440", for checklists. */
    public function displayName(): string
    {
        return trim(implode(' ', array_filter([$this->asset_tag, $this->manufacturer?->name, $this->model ?: $this->name]))) ?: 'Equipment';
    }

    /** @return BelongsTo<Vendor, $this> The recycler or buyer it went to. */
    public function disposalVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'disposal_vendor_id');
    }
}
