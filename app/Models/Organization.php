<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantScope;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company whose equipment is tracked: the tenant itself, or one of an
 * MSP's clients. Assets, employees and locations belong to an organization.
 * The first is the company's own; any more are an MSP's clients.
 */
class Organization extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'org';

    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug'];

    protected function casts(): array
    {
        return ['qr_settings' => 'array', 'reminder_list' => 'array'];
    }

    protected static function booted(): void
    {
        // Packages set up the new organization's row (CompanyCreatedRegistry). It is a client when the company already
        // has one: the first is the company's own, created by CreateTenant.
        static::creating(function (Organization $organization) {
            $client = static::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $organization->tenant_id)->exists();
            app(CompanyCreatedRegistry::class)->runOrganizationCreating($organization, $client);
        });
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** The organization sign up created: the tenant's own company or the person themselves. */
    public function isTheTenantItself(): bool
    {
        return (int) $this->tenant?->defaultOrganization()->getKey() === (int) $this->getKey();
    }
}
