<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Permissions;
use App\Features\Feature;
use App\Features\FeatureGate;
use App\Features\FeatureKey;
use App\Features\FeatureRegistry;
use App\Models\Concerns\HasPublicId;
use App\Support\Hostname;
use App\Tenancy\ClientsMode;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\CompanyDomains;
use App\Tenancy\TenantScope;
use App\Tenancy\TenantUrlBuilder;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\LogOptions;

/**
 * The account that signs in and pays: an MSP, a company, or one person.
 * Everything a tenant owns also belongs to one of its organizations.
 */
class Tenant extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'ten';

    /** Never written to the activity log; packages add their own (packageColumns()). */
    protected array $auditExcept = ['vault_key'];

    /** @var array{casts: array<string, string>, auditExcept: list<string>} what packages say about their own columns */
    private static array $packageColumns = ['casts' => [], 'auditExcept' => []];

    use Audited {
        getActivitylogOptions as private auditedOptions;
    }

    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name', 'timezone'];

    /** Matches the column default, so a new instance knows its zone before a refresh. */
    protected $attributes = ['timezone' => 'UTC'];

    protected function casts(): array
    {
        return [
            'manages_clients' => 'boolean',
            'vault_enabled_at' => 'datetime',
            'clients_delete_on' => 'date',
            'settings' => 'array',
            'feature_overrides' => 'array',
            'library_submissions_off_at' => 'datetime',
            'staged_at' => 'datetime',
            ...self::$packageColumns['casts'],
        ];
    }

    /**
     * A package's own columns on tenants, from its service provider's boot(): their casts, and the ones never written
     * to the activity log, such as a token's hash.
     *
     * @api
     *
     * @param  array<string, string>  $casts
     * @param  list<string>  $auditExcept
     */
    public static function packageColumns(array $casts = [], array $auditExcept = []): void
    {
        self::$packageColumns['casts'] = [...self::$packageColumns['casts'], ...$casts];
        self::$packageColumns['auditExcept'] = array_values(array_unique([...self::$packageColumns['auditExcept'], ...$auditExcept]));
    }

    public function getActivitylogOptions(): LogOptions
    {
        $options = $this->auditedOptions();
        $options->logExceptAttributes = [...$options->logExceptAttributes, ...self::$packageColumns['auditExcept']];

        return $options;
    }

    /**
     * Built in equipment fields a tenant can hide, leave optional or require.
     * Type is always shown and required; custom fields carry their own flag.
     * Status and notes can be hidden but never required.
     */
    public const CONFIGURABLE_ASSET_FIELDS = [
        'manufacturer_id' => 'Make',
        'model' => 'Model',
        'serial_number' => 'Serial number',
        'asset_tag' => 'Asset tag',
        'name' => 'Name or hostname',
        'status' => 'Status',
        'condition' => 'Condition',
        'location_id' => 'Location',
        'room' => 'Room',
        'department_id' => 'Department',
        'purchased_at' => 'Purchase date',
        'purchase_price' => 'Price',
        'vendor_id' => 'Vendor',
        'warranty_contract_id' => 'Warranty contract',
        'order_number' => 'Order number',
        'warranty_expires_at' => 'Warranty expiry',
        'notes' => 'Notes',
    ];

    public const NEVER_REQUIRED = ['status', 'notes'];

    /** hidden | optional | required, for one built in equipment field. */
    public function assetFieldMode(string $field): string
    {
        $modes = $this->settings['asset_fields'] ?? [];
        $mode = $modes[$field] ?? (in_array($field, $this->settings['required_asset_fields'] ?? [], true) ? 'required' : 'optional');

        return $mode === 'required' && in_array($field, self::NEVER_REQUIRED, true) ? 'optional' : $mode;
    }

    /** The one feature check every gate uses, decided by the bound FeatureGate. */
    public function hasFeature(FeatureKey|string $feature): bool
    {
        return app(FeatureGate::class)->has($this, $feature instanceof FeatureKey ? $feature : app(FeatureRegistry::class)->from($feature));
    }

    /** A limit in force, decided by the bound FeatureGate. Null means unlimited. */
    public function limit(FeatureKey $feature): ?int
    {
        return app(FeatureGate::class)->limit($this, $feature);
    }

    /** Whether the company manages clients, decided by the bound ClientsMode. */
    public function managesClients(): bool
    {
        return app(ClientsMode::class)->on($this);
    }

    public function showsAssetField(string $field): bool
    {
        return $this->assetFieldMode($field) !== 'hidden';
    }

    /**
     * The company's default field for the equipment form: the chosen one while it shows, else Serial number, else the
     * first field that shows. Null when every one is hidden.
     */
    public function defaultAssetField(): ?string
    {
        $shown = array_values(array_filter(array_keys(self::CONFIGURABLE_ASSET_FIELDS), fn ($f) => $this->showsAssetField($f)));
        $chosen = $this->settings['default_asset_field'] ?? null;

        return match (true) {
            in_array($chosen, $shown, true) => $chosen,
            in_array('serial_number', $shown, true) => 'serial_number',
            default => $shown[0] ?? null,
        };
    }

    /** @return list<string> */
    public function requiredAssetFields(): array
    {
        return array_values(array_filter(array_keys(self::CONFIGURABLE_ASSET_FIELDS), fn ($f) => $this->assetFieldMode($f) === 'required'));
    }

    /**
     * The company's active Admins. There is no owner: every Admin is equal, and the
     * company must always keep at least one.
     *
     * @return Builder<User>
     */
    public function admins(): Builder
    {
        return User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->getKey())->whereNull('deactivated_at')
            ->whereIn('id', DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.tenant_id', $this->getKey())->where('roles.name', Permissions::ADMIN)
                ->where('model_has_roles.model_type', (new User)->getMorphClass())->select('model_has_roles.model_id'));
    }

    /** The earliest active Admin, usually whoever signed up: the person onboarding tips are written for. */
    public function firstAdmin(): ?User
    {
        return $this->admins()->orderBy('id')->first();
    }

    /**
     * Its short name or abbreviation where the full name does not fit (tab titles, the phone header, labels); its name
     * without one.
     */
    public function shortName(): string
    {
        return filled($this->short_name) ? (string) $this->short_name : (string) $this->name;
    }

    /**
     * An absolute URL on this tenant's own host.
     */
    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$this->host().'/'.ltrim($path, '/');
    }

    /** The address links, emails and labels use, as the bound TenantUrlBuilder decides. */
    public function host(): string
    {
        return app(TenantUrlBuilder::class)->host($this);
    }

    /** The company's address on tekstacks.com, which works for passkeys even when it has its own domain. */
    public function subdomainUrl(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$this->subdomainHost().'/'.ltrim($path, '/');
    }

    public function subdomainHost(): string
    {
        return $this->slug.'.'.config('tenancy.base_domain');
    }

    /**
     * Where a passkey handoff returns: the hostname of the company's own the person came from, else its main one
     * (CompanyDomains). Only hostnames that serve the company qualify, so the handoff cannot be pointed at another
     * host.
     */
    public function handoffHost(mixed $from): ?string
    {
        $domains = app(CompanyDomains::class);
        $from = is_string($from) ? Hostname::normalize($from) : null;

        return $from !== null && in_array($from, $domains->serving($this), true) ? $from : $domains->primary($this);
    }

    /** Warnings site admins filed on the company, newest first. @return HasMany<TenantWarning, $this> */
    public function warnings(): HasMany
    {
        return $this->hasMany(TenantWarning::class)->latest('id');
    }

    /**
     * A named route on this tenant's host, whatever host the link is generated
     * from (sign up on app., a queued job).
     */
    public function route(string $name, array $parameters = []): string
    {
        URL::forceRootUrl(rtrim($this->url(), '/'));

        try {
            return route($name, $parameters);
        } finally {
            URL::forceRootUrl(null);
        }
    }

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant) {
            app(CompanyCreatedRegistry::class)->runCreating($tenant);
        });
    }

    public function staged(): bool
    {
        return $this->staged_at !== null;
    }

    /** @return HasMany<Organization, $this> */
    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    /**
     * The organization a tenant starts with. Sign up creates it together with
     * the tenant, so every tenant has one.
     */
    public function defaultOrganization(): Organization
    {
        // The relation already limits this to the tenant, so it is safe to read
        // before the tenant is the current one, as ResolveTenant and sign up do.
        return $this->organizations()->withoutGlobalScope(TenantScope::class)->oldest('id')->firstOrFail();
    }

    /**
     * The company's other organizations, by name: an MSP's clients. Under the core's one organization per company there
     * are none.
     *
     * @return Collection<int, Organization>
     */
    public function clients(): Collection
    {
        return $this->organizations()->withoutGlobalScope(TenantScope::class)->whereKeyNot($this->defaultOrganization()->getKey())->orderBy('name')->get();
    }
}
