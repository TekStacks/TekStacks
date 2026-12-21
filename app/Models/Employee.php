<?php

namespace App\Models;

use App\Audit\Activity;
use App\Audit\Audited;
use App\Checklists\StartOnChange;
use App\Events\EmployeeEmailChanged;
use App\Events\EmployeeLeft;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Someone equipment can be assigned to. Never deleted: a person who leaves
 * is marked as left, so custody history keeps their name.
 */
class Employee extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'emp';

    use Audited;
    use BelongsToOrganization;

    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    protected $fillable = ['name', 'email', 'location_id', 'department_id', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor', 'account_enabled'];

    /** Set by a directory sync's first run: these people already work here, so no onboarding starts. */
    public bool $existingStaff = false;

    protected $attributes = [
        'account_enabled' => true,
        'is_contractor' => false,
        'source' => 'manual',
    ];

    protected function casts(): array
    {
        return [
            'account_enabled' => 'boolean',
            'is_contractor' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $employee) {
            $employee->email = filled($employee->email) ? strtolower(trim($employee->email)) : null;
        });

        // Added by hand, the Add employee form's own toggle decides.
        static::created(function (Employee $employee) {
            if ($employee->account_enabled && $employee->source !== 'manual' && ! $employee->existingStaff) {
                app(StartOnChange::class)($employee, 'onboard');
            }
        });

        static::updated(function (Employee $employee) {
            // Announced whichever path changed them, so modules end what the person had open.
            if ($employee->wasChanged('account_enabled') && ! $employee->account_enabled) {
                app(StartOnChange::class)($employee, 'offboard');
                EmployeeLeft::dispatch($employee);
            }
            if ($employee->wasChanged('email')) {
                EmployeeEmailChanged::dispatch($employee);
            }
        });
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsToMany<Asset, $this> the equipment they hold now: their open custody holdings */
    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'asset_custody', 'employee_id', 'asset_id')->wherePivotNull('ended_at')
            ->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return HasMany<LicenseSeat, $this> the license seats given to them */
    public function seats(): HasMany
    {
        return $this->hasMany(LicenseSeat::class);
    }

    /** @return MorphMany<Checklist, $this> their onboarding, offboarding and other checklists */
    public function checklists(): MorphMany
    {
        return $this->morphMany(Checklist::class, 'subject')->withoutGlobalScope(OrganizationScope::class);
    }

    /** "Jane Doe - West Branch / Accounting - Accounting Technician 2", leaving out what is not set. */
    public function summary(): string
    {
        $place = implode(' / ', array_filter([$this->location?->name, $this->department?->name]));

        return implode(' - ', array_filter([$this->name, $place, $this->job_title]));
    }

    /** When they were last marked as left, from the audit log; null while current or when no entry says. */
    public function leftAt(): ?CarbonInterface
    {
        if ($this->account_enabled) {
            return null;
        }

        return Activity::where('subject_type', $this->getMorphClass())->where('subject_id', $this->getKey())
            ->where('properties->attributes->account_enabled', false)->latest('id')->first()?->created_at;
    }

    public function scopeCurrent(Builder $query): void
    {
        $query->where('account_enabled', true);
    }
}
