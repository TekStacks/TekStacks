<?php

namespace App\Models;

use App\Jobs\GeocodeLocation;
use App\Maps\MapProvider;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\IsOrganizationList;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where equipment lives and people work. Beyond its name it may have a street address, any number of labeled phone and
 * fax numbers (`phones`, a list of {label, number, kind}), a branch manager (one of the client's employees), notes and
 * custom field values, and one image, such as the front of the building. `phone`
 * and `fax` are read only: the number of the first entry of each kind.
 */
class Location extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'loc';

    use IsOrganizationList;

    /** What the location form and its write class take, besides the name. */
    public const DETAILS = ['address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country', 'latitude', 'longitude', 'phones', 'manager_employee_id', 'notes', 'custom'];

    /** The address fields the map lookup reads; changing any of them looks its coordinates up again. Address line 2 is not one. */
    public const ADDRESS = ['address_line1', 'city', 'region', 'postal_code', 'country'];

    /** What each number is. */
    public const PHONE_KINDS = ['phone' => 'Phone', 'fax' => 'Fax'];

    /** The labels the form offers; any label may be typed. */
    public const PHONE_LABELS = ['Main', 'Direct', 'Toll free', 'Fax'];

    public const MAX_PHONES = 20;

    protected $fillable = self::DETAILS;

    /**
     * The image and its focus point are set and removed by App\Locations\LocationImage, which records them in words;
     * the key is never logged.
     */
    protected array $auditExcept = ['image_file_id', 'image_focus_x', 'image_focus_y'];

    protected function casts(): array
    {
        return ['phones' => 'array', 'custom' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'geocoded_at' => 'datetime',
            'coordinates_by_hand' => 'boolean', 'image_focus_x' => 'integer', 'image_focus_y' => 'integer'];
    }

    /**
     * A new or changed address forgets the old coordinates and is looked up again on the queue, unless the
     * same save sets coordinates itself (the demo does) or the coordinates were entered by hand. Coordinates cleared
     * with no lookup on record are looked up again.
     */
    protected static function booted(): void
    {
        static::created(fn (Location $location) => $location->latitude === null && $location->lookUpAddress());
        static::updated(function (Location $location) {
            if ($location->wasChanged(['latitude', 'longitude']) && ! $location->placed() && $location->geocoded_at === null) {
                $location->lookUpAddress();
            } elseif ($location->wasChanged(self::ADDRESS) && ! $location->wasChanged(['latitude', 'longitude']) && ! $location->coordinates_by_hand) {
                // Straight to the row: the model in hand may hold coordinates a job wrote since it was loaded.
                static::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereKey($location->getKey())->update(['latitude' => null, 'longitude' => null, 'geocoded_at' => null]);
                $location->forceFill(['latitude' => null, 'longitude' => null, 'geocoded_at' => null])->syncOriginalAttributes(['latitude', 'longitude', 'geocoded_at']);
                $location->lookUpAddress();
            }
        });
    }

    /** Queues the lookup of this location's coordinates, when it has an address and a map provider is set up. */
    private function lookUpAddress(): void
    {
        if ($this->hasAddress() && app(MapProvider::class)->enabled()) {
            GeocodeLocation::dispatch($this->tenant_id, $this->getKey())->afterCommit();
        }
    }

    /** The first phone number, or null. Read only: numbers are written as the phones list. */
    protected function phone(): Attribute
    {
        return Attribute::get(fn () => $this->firstNumber('phone'));
    }

    /** The first fax number, or null. Read only, as phone. */
    protected function fax(): Attribute
    {
        return Attribute::get(fn () => $this->firstNumber('fax'));
    }

    /**
     * The phones entries that have a number. Writes require one, but hand edited or migrated JSON may hold an entry
     * without, which readers leave out.
     *
     * @return list<array{label?: ?string, number: string, kind?: string}>
     */
    public function numberedPhones(): array
    {
        return array_values(array_filter($this->phones ?? [], fn (array $entry) => filled($entry['number'] ?? null)));
    }

    /**
     * A phones entry's caption: its label and kind ("Accounting, Fax"), or the kind alone when the label is blank or
     * is the kind's own name.
     *
     * @param  array{label?: ?string, kind?: string}  $entry
     */
    public static function phoneCaption(array $entry): string
    {
        $kind = self::PHONE_KINDS[($entry['kind'] ?? 'phone') === 'fax' ? 'fax' : 'phone'];
        $label = trim((string) ($entry['label'] ?? ''));

        return $label === '' || strcasecmp($label, $kind) === 0 ? $kind : "{$label}, {$kind}";
    }

    private function firstNumber(string $kind): ?string
    {
        foreach ($this->numberedPhones() as $entry) {
            if (($entry['kind'] ?? 'phone') === $kind) {
                return $entry['number'];
            }
        }

        return null;
    }

    /** Enough of an address to find on a map: a street or a city, not a country alone. */
    public function hasAddress(): bool
    {
        return filled($this->address_line1) || filled($this->city);
    }

    public function placed(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** @return HasMany<Asset, $this> */
    public function equipment(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * The one image of the location, such as the front of the building (App\Locations\LocationImage).
     *
     * @return BelongsTo<File, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id')->whereNull('content_deleted_at');
    }

    /**
     * The point of the image the header keeps in view, as percentages of its width and height; the center when none
     * is set.
     *
     * @return array{0: int, 1: int}
     */
    public function imageFocus(): array
    {
        return [$this->image_focus_x ?? 50, $this->image_focus_y ?? 50];
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return list<string> The address as lines a person reads: street, city line, country. */
    public function addressLines(): array
    {
        return array_values(array_filter([$this->address_line1, $this->address_line2, $this->cityLine(), $this->country], filled(...)));
    }

    /** The address the map provider looks up: every line but address line 2, since a suite or floor stops it finding the street. */
    public function lookupQuery(): string
    {
        return implode(', ', array_filter([$this->address_line1, $this->cityLine(), $this->country], filled(...)));
    }

    /** City, region and postal code as one line, for example "Port Washington, WI 53074". */
    private function cityLine(): string
    {
        return trim(implode(' ', array_filter([
            trim(implode(', ', array_filter([$this->city, $this->region], filled(...)))),
            $this->postal_code,
        ], filled(...))));
    }

    /** The map provider's public map search for the address, or null without an address or a provider. */
    public function mapUrl(): ?string
    {
        $lines = $this->addressLines();

        return $lines === [] ? null : app(MapProvider::class)->searchUrl(implode(', ', $lines));
    }
}
