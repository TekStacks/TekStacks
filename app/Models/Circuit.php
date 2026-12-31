<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A circuit: internet, MPLS, VPLS, point to point, dark fiber or cellular, from a provider, or a point to point or dark
 * fiber one the company owns. Its kind, called its type on screen, says which ends it has: the a end holds an internet or cellular circuit's location, or where any other runs
 * from, and the z end where it runs to. A cellular circuit is known by its line, IMEI and SIM rather than a circuit ID.
 * Its published services are what its public addresses front; a site with no internet of its own names the circuit it
 * reaches the internet through.
 */
class Circuit extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cir';

    public const KINDS = ['internet' => 'Internet', 'mpls' => 'MPLS', 'vpls' => 'VPLS / Metro Ethernet', 'p2p' => 'Point to point', 'dark_fiber' => 'Dark fiber', 'cellular' => 'Cellular', 'other' => 'Other'];

    /** Kinds whose Z end is the provider itself. */
    public const TO_PROVIDER = ['internet', 'cellular'];

    /** Each kind in a line, for someone picking one. */
    public const EXPLAINED = [
        'internet' => 'A connection to the internet at one location.',
        'mpls' => 'A connection from one location into a private network the provider runs.',
        'vpls' => 'An Ethernet connection from one location into a private network the provider runs.',
        'p2p' => 'A private connection that joins two locations.',
        'dark_fiber' => 'Bare fiber between two locations, lit by your own equipment.',
        'cellular' => 'A wireless connection with a SIM, such as a hotspot or a backup router.',
        'other' => 'Anything the other types do not describe.',
    ];

    /** The ends each kind has, as people read them: its one location, or where it runs from and to. */
    public const ENDS = ['internet' => ['a' => 'Location'], 'mpls' => ['a' => 'From', 'z' => 'To'], 'vpls' => ['a' => 'From', 'z' => 'To'],
        'p2p' => ['a' => 'From', 'z' => 'To'], 'dark_fiber' => ['a' => 'From', 'z' => 'To'], 'cellular' => ['a' => 'Location'], 'other' => ['a' => 'From', 'z' => 'To']];

    /** The ends a circuit of each kind needs. */
    public const REQUIRED_ENDS = ['internet' => ['a'], 'mpls' => ['a'], 'vpls' => ['a'], 'p2p' => ['a', 'z'], 'dark_fiber' => ['a', 'z'], 'cellular' => [], 'other' => ['a']];

    /** What the provider owes an internet circuit: capacity of its own, or a share of everyone's. */
    public const INTERNET_SERVICES = ['dedicated' => 'Dedicated (DIA)', 'broadband' => 'Broadband'];

    /** The kinds a company can own, with no provider. */
    public const OWNABLE = ['p2p', 'dark_fiber'];

    /** Why a circuit of another kind cannot be owned. */
    public const ONLY_OWNABLE = 'Only Point to point and Dark fiber circuits can be owned.';

    /** Why a circuit of another kind takes no internet service. */
    public const ONLY_INTERNET_HAS_SERVICE = 'Only Internet circuits have an internet service.';

    /** What comes with a provider, so an owned circuit has none of it. */
    public const FROM_PROVIDER = ['vendor_id', 'support_phone', 'account_number', 'billing_account_number', 'internal_account_number', 'monthly_cost'];

    public const STATUSES = ['active' => 'Active', 'planned' => 'Planned', 'disconnected' => 'Disconnected'];

    protected $fillable = ['vendor_id', 'owned', 'circuit_id', 'secondary_circuit_id', 'kind', 'internet_service', 'speed', 'line_number', 'imei', 'sim_iccid', 'status',
        'a_location_id', 'a_asset_id', 'z_location_id', 'z_asset_id', 'private_network_id', 'subnet_id', 'upstream_circuit_id', 'replaces_circuit_id', 'support_phone', 'account_number',
        'billing_account_number', 'internal_account_number', 'monthly_cost', 'planned_install_on', 'installed_on', 'disconnected_on', 'notes'];

    protected $attributes = ['owned' => false];

    /** A deleted circuit's files stay in Files; only the links to the circuit go. */
    protected static function booted(): void
    {
        static::deleted(fn (Circuit $circuit) => DB::table('file_subjects')->where('subject_type', $circuit->getMorphClass())->where('subject_id', $circuit->getKey())->delete());
    }

    protected function casts(): array
    {
        return ['owned' => 'boolean', 'monthly_cost' => 'decimal:2', 'planned_install_on' => 'date', 'installed_on' => 'date', 'disconnected_on' => 'date'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Subnet, $this> Its IP block: the subnet holding its public addresses. */
    public function subnet(): BelongsTo
    {
        return $this->belongsTo(Subnet::class);
    }

    /**
     * @return BelongsTo<Circuit, $this> The circuit this one reaches the internet through, such as a branch on a fiber
     *                                   ring.
     */
    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Circuit::class, 'upstream_circuit_id');
    }

    /** @return HasMany<Circuit, $this> The circuits that reach the internet through this one. */
    public function downstream(): HasMany
    {
        return $this->hasMany(Circuit::class, 'upstream_circuit_id');
    }

    /** @return BelongsTo<Circuit, $this> The circuit this one replaces. */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(Circuit::class, 'replaces_circuit_id');
    }

    /** The circuit this one took over from while that one is not disconnected, or null, as when this one is not active. */
    public function replacedInService(): ?Circuit
    {
        return $this->status === 'active' ? $this->replaces()->where('status', '!=', 'disconnected')->first() : null;
    }

    /** @return HasMany<Circuit, $this> The circuits that replace this one. */
    public function replacedBy(): HasMany
    {
        return $this->hasMany(Circuit::class, 'replaces_circuit_id');
    }

    /** @return HasMany<PublishedService, $this> */
    public function publishedServices(): HasMany
    {
        return $this->hasMany(PublishedService::class)->orderByRaw('external_address is null')->orderBy('external_address')->orderBy('name');
    }

    /** @return BelongsTo<Location, $this> */
    public function aLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'a_location_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function aAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'a_asset_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function zLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'z_location_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function zAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'z_asset_id');
    }

    /** @return BelongsTo<PrivateNetwork, $this> The private network it runs into, in place of a second location. */
    public function privateNetwork(): BelongsTo
    {
        return $this->belongsTo(PrivateNetwork::class);
    }

    /**
     * Circuits with either end at the location: recorded there, or with no location recorded and landing on equipment
     * that is there.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithEndAt(Builder $query, int $locationId): void
    {
        $query->where(function (Builder $ends) use ($locationId) {
            foreach (['a', 'z'] as $end) {
                $ends->orWhere("{$end}_location_id", $locationId)
                    ->orWhere(fn (Builder $q) => $q->whereNull("{$end}_location_id")
                        ->whereIn("{$end}_asset_id", Asset::where('location_id', $locationId)->select('id')));
            }
        });
    }

    /**
     * Where an end is: its recorded location, or else the location of the equipment it lands on.
     *
     * @param  string  $end  a or z
     */
    public function endLocation(string $end): ?Location
    {
        return $end === 'a' ? $this->aLocation ?? $this->aAsset?->location : $this->zLocation ?? $this->zAsset?->location;
    }

    /**
     * The fields one kind has and another does not: the far end, its private network, whether it is owned, the internet
     * service, and what identifies a cellular line.
     *
     * @return list<string>
     */
    public static function fieldsLost(string $from, string $to): array
    {
        return [
            ...(isset(self::ENDS[$from]['z']) && ! isset(self::ENDS[$to]['z']) ? ['z_location_id', 'z_asset_id'] : []),
            ...($from !== $to && isset(PrivateNetwork::KINDS[$from]) ? ['private_network_id'] : []),
            ...(in_array($from, self::OWNABLE, true) && ! in_array($to, self::OWNABLE, true) ? ['owned'] : []),
            ...($from === 'internet' && $to !== 'internet' ? ['internet_service'] : []),
            ...($from === 'cellular' && $to !== 'cellular' ? ['line_number', 'imei', 'sim_iccid'] : []),
        ];
    }

    /**
     * Why a circuit of a kind is incomplete, by each end it needs and lacks. One whose far end is the provider has its
     * location on either end.
     *
     * @param  list<string>  $given  the ends with a location, a or z
     * @return array<string, string>
     */
    public static function missingEnds(string $kind, array $given): array
    {
        if ($given !== [] && in_array($kind, self::TO_PROVIDER, true)) {
            return [];
        }
        $missing = [];
        foreach (array_diff(self::REQUIRED_ENDS[$kind] ?? [], $given) as $end) {
            $missing[$end] = self::KINDS[$kind].' circuits need a '.(isset(self::ENDS[$kind]['z']) ? self::ENDS[$kind][$end].' location' : 'location').'.';
        }

        return $missing;
    }

    /**
     * The ends' fields as the form asks for them. An internet or cellular circuit located on its z end alone reads as
     * located on its a end.
     *
     * @return array<string, ?int>
     */
    public function endFields(): array
    {
        $ends = $this->only(['a_location_id', 'a_asset_id', 'z_location_id', 'z_asset_id']);
        if (in_array($this->kind, self::TO_PROVIDER, true) && $ends['a_location_id'] === null && $ends['a_asset_id'] === null) {
            return ['a_location_id' => $ends['z_location_id'], 'a_asset_id' => $ends['z_asset_id'], 'z_location_id' => null, 'z_asset_id' => null];
        }

        return $ends;
    }

    /** @return Collection<int, Location> The locations its ends are at, none, one or two. */
    public function endLocations(): Collection
    {
        return collect([$this->endLocation('a'), $this->endLocation('z')])->filter()->unique(fn (Location $end) => $end->getKey())->values();
    }

    /** Whether either end is at the location. */
    public function endsAt(Location $location): bool
    {
        return $this->endLocations()->contains(fn (Location $end) => $end->is($location));
    }

    /** The other location the circuit reaches from this one, or null when none is recorded. */
    public function farLocation(Location $here): ?Location
    {
        return $this->endLocations()->first(fn (Location $end) => ! $end->is($here));
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** "Dedicated (DIA)" or "Broadband", or null while the circuit says neither. */
    public function internetServiceLabel(): ?string
    {
        return self::INTERNET_SERVICES[$this->internet_service] ?? null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Its status in a sentence, with its date: "active", "planned for Jan 15, 2027" or "disconnected Jan 20, 2027". */
    public function statusInWords(): string
    {
        return match (true) {
            $this->status === 'planned' && $this->planned_install_on !== null => 'planned for '.$this->planned_install_on->toFormattedDateString(),
            $this->status === 'disconnected' && $this->disconnected_on !== null => 'disconnected '.$this->disconnected_on->toFormattedDateString(),
            default => strtolower($this->statusLabel()),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'planned' => 'info',
            default => 'gray',
        };
    }

    /** Its provider by name, "Owned" when the company owns it, or null when no provider is recorded. */
    public function providerName(): ?string
    {
        return $this->owned ? 'Owned' : $this->vendor?->name;
    }

    /** "Comcast Internet 8471-22" or "Owned Dark fiber RUN-7"; a cellular circuit by its line. */
    public function label(): string
    {
        return trim(implode(' ', array_filter([$this->providerName(), $this->kindLabel(), $this->circuit_id ?? $this->line_number])));
    }

    /**
     * The name of where a circuit runs from (a) or to (z). An internet or cellular one runs from its location, whichever
     * end holds it, to its provider unless a second location is recorded. One on a private network runs to the network.
     */
    public function endName(string $end): string
    {
        if (! in_array($this->kind, self::TO_PROVIDER, true)) {
            return $this->endLocation($end)?->name ?? ($end === 'z' ? $this->privateNetwork?->name : null) ?? 'Not recorded';
        }
        $from = $this->endLocation('a') ?? $this->endLocation('z');

        return $end === 'a' ? ($from?->name ?? 'Not recorded')
            : ($this->endLocation('a') === null ? null : $this->endLocation('z')?->name) ?? $this->vendor?->name ?? 'The provider';
    }

    /**
     * The ends to show, each with its word: those its kind has, an internet or cellular circuit's location on the end
     * that holds it, with any other end recorded as its far end. One on a private network has no second location.
     *
     * @return array<string, string>
     */
    public function shownEnds(): array
    {
        if (! in_array($this->kind, self::TO_PROVIDER, true)) {
            return Arr::except(self::ENDS[$this->kind] ?? self::ENDS['other'], $this->private_network_id === null ? [] : ['z']);
        }
        [$at, $far] = $this->endLocation('a') === null && $this->endLocation('z') !== null ? ['z', 'a'] : ['a', 'z'];
        $recorded = $this->endLocation($far) !== null || $this->getAttribute("{$far}_asset_id") !== null;

        return [$at => self::ENDS[$this->kind]['a'], ...($recorded ? [$far => 'Far end'] : [])];
    }

    /** The support number: the circuit's own, or the provider's Support contact's. */
    public function supportPhone(): ?string
    {
        return $this->support_phone ?? $this->vendor?->supportPhone();
    }
}
