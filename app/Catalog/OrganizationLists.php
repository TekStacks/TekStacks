<?php

namespace App\Catalog;

use App\Auth\Actor;
use App\Models\Accessory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Locations, departments and accessories: the flat lists kept per client. Entries are archived, never deleted. Each
 * needs catalog.manage. A location also has details: its address, labeled phone and fax numbers, branch manager, notes
 * and custom fields; naming a manager also needs employees.view, since it picks one of the client's people. `phones` is
 * the whole list: given replaces it, null or an empty list clears it, left out keeps it. `phone` and `fax` are read
 * only and not taken. `latitude` and `longitude` are given together: coordinates given are kept as entered by hand,
 * so the address lookup never replaces them; both null clears them and looks the address up again.
 */
final class OrganizationLists
{
    public const MODELS = [Location::class, Department::class, Accessory::class];

    /** @param  class-string<Location|Department|Accessory>  $model */
    public function create(?Actor $actor, string $model, string $name): Location|Department|Accessory
    {
        Authorize::to($actor, 'catalog.manage');
        $this->validate($model, $name);

        return $model::create(['name' => trim($name)]);
    }

    /**
     * The entry with this name, added when missing: what a form's "add one" offers, where a name already on the list
     * is simply picked.
     *
     * @param  class-string<Location|Department|Accessory>  $model
     */
    public function named(?Actor $actor, string $model, string $name): Location|Department|Accessory
    {
        Authorize::to($actor, 'catalog.manage');
        $this->validate($model, $name, unique: false);

        return $model::named($name);
    }

    /**
     * Adds a location to the current client, or changes one: the name and any details given. Only the fields given
     * change on an edit.
     *
     * @param  array<string, mixed>  $data  name and Location::DETAILS; manager_employee_id an integer key in the client
     * @param  bool  $byHand  false when the coordinates given were looked up from the address elsewhere, as an import's
     *                        are: they are kept as looked up, and the address is not looked up again
     */
    public function saveLocation(?Actor $actor, ?Location $location, array $data, bool $byHand = true): Location
    {
        Authorize::to($actor, 'catalog.manage');
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, Arr::only($data, ['name', ...Location::DETAILS]));
        if (array_key_exists('phones', $data)) {
            $data['phones'] = $this->phones($data['phones']);
        }
        if (array_key_exists('manager_employee_id', $data) && (int) $data['manager_employee_id'] !== (int) $location?->manager_employee_id) {
            Authorize::to($actor, 'employees.view');
        }
        if (array_key_exists('name', $data) || $location === null) {
            $this->validate(Location::class, (string) ($data['name'] ?? ''), $location);
        }
        if (array_key_exists('custom', $data)) {
            CustomValues::assertKnown('location', $data['custom']);
            $data['custom'] = CustomValues::merge($location?->custom, $data['custom']);
        }
        if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
            $data += ['latitude' => null, 'longitude' => null];
        }
        $organizationId = $location?->organization_id ?? app(Tenancy::class)->organization()->getKey();

        Validator::make($data, [
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'phones' => ['nullable', 'array', 'max:'.Location::MAX_PHONES],
            'phones.*.label' => ['nullable', 'string', 'max:30'],
            'phones.*.number' => ['required', 'string', 'max:50'],
            'phones.*.kind' => ['required', 'in:'.implode(',', array_keys(Location::PHONE_KINDS))],
            'manager_employee_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Employee::withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)->whereKey($value)->exists() || $fail('Pick one of this client\'s employees.')],
            'notes' => ['nullable', 'string', 'max:65535'],
            'custom' => ['nullable', 'array'],
            ...CustomValues::rules(array_key_exists('custom', $data) ? CustomValues::fields('location') : []),
        ], [], ['address_line1' => 'address', 'address_line2' => 'address line 2', 'region' => 'state or region', 'postal_code' => 'postal code',
            'manager_employee_id' => 'branch manager', 'phones.*.label' => 'label', 'phones.*.number' => 'number', 'phones.*.kind' => 'kind'])->validate();

        if (array_key_exists('name', $data)) {
            $data['name'] = trim((string) $data['name']);
        }
        $marks = $this->coordinates($location, $data, $byHand);
        $location ??= new Location;
        $location->forceFill($marks)->fill($data)->save();

        return $location;
    }

    /**
     * Takes the coordinates out of $data when they are not a change, else rounds them to 7 decimals and returns what
     * marks them: entered by hand, looked up, or cleared with no lookup on record so the address is looked up again.
     *
     * @param  array<string, mixed>  $data
     * @return array{coordinates_by_hand?: bool, geocoded_at?: Carbon|null}
     */
    private function coordinates(?Location $location, array &$data, bool $byHand): array
    {
        if (! array_key_exists('latitude', $data)) {
            return [];
        }
        $given = $data['latitude'] === null ? [null, null] : [round((float) $data['latitude'], 7), round((float) $data['longitude'], 7)];
        if ($given === [$location?->latitude, $location?->longitude]) {
            unset($data['latitude'], $data['longitude']);

            return [];
        }
        [$data['latitude'], $data['longitude']] = $given;

        $placed = $given[0] !== null;

        return ['coordinates_by_hand' => $placed && $byHand, 'geocoded_at' => $placed && ! $byHand ? now() : null];
    }

    /**
     * A phones list as stored: each entry trimmed to its label, number and kind, a blank label null, kind phone when
     * left out, entries without a number dropped. Null when nothing is left; anything not a list is left for the rules.
     */
    private function phones(mixed $phones): mixed
    {
        if (! is_array($phones)) {
            return $phones;
        }
        $clean = fn (mixed $v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        $list = [];
        foreach ($phones as $entry) {
            if (! is_array($entry)) {
                $list[] = $entry;

                continue;
            }
            $number = $clean($entry['number'] ?? null);
            if ($number === null) {
                continue;
            }
            $list[] = ['label' => $clean($entry['label'] ?? null), 'number' => $number, 'kind' => $clean($entry['kind'] ?? null) ?? 'phone'];
        }

        return $list === [] ? null : $list;
    }

    public function rename(?Actor $actor, Location|Department|Accessory $entry, string $name): void
    {
        Authorize::to($actor, 'catalog.manage');
        $this->validate($entry::class, $name, $entry);

        $entry->update(['name' => trim($name)]);
    }

    public function archive(?Actor $actor, Location|Department|Accessory $entry, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $entry->forceFill(['archived_at' => $archived ? now() : null])->save();
    }

    /** Removes an entry, for an import undone before anything used it. */
    public function delete(?Actor $actor, Location|Department|Accessory $entry): void
    {
        Authorize::to($actor, 'catalog.manage');

        $entry->delete();
    }

    /** @param  class-string<Location|Department|Accessory>  $model */
    private function validate(string $model, string $name, Location|Department|Accessory|null $except = null, bool $unique = true): void
    {
        if (! in_array($model, self::MODELS, true)) {
            throw new InvalidArgumentException("{$model} is not a client list.");
        }

        Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:120', ...($unique ? [
            fn (string $attribute, mixed $value, \Closure $fail) => ! $model::where('name', $value)->whereKeyNot($except?->getKey() ?? 0)->exists()
                || $fail('That is already on the list.'),
        ] : [])]])->validate();
    }
}
