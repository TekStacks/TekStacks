<?php

namespace App\Imports;

use App\Assets\Custody;
use App\Assets\MacAddress;
use App\Assets\SaveAsset;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\AssetMacAddress;
use App\Models\Employee;
use App\Models\Status;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Equipment as a row carries it: its type, make, status, location and department by name, its MAC addresses, and the
 * email of the person it is assigned to. Reads equipment's value for a field as a row would carry it, and turns a row's
 * values into what the equipment write class takes. MAC addresses are one value listing each by commas, its label in
 * parentheses after it ("AA:BB:CC:DD:EE:01 (Wi-Fi), AA:BB:CC:DD:EE:02"); a row's are added to those the equipment has.
 */
final class IncomingEquipment
{
    /** @var array<string, array{0: string, 1: string}> each named field: the record type of its list, and the column naming the entry */
    public const LISTS = [
        'type' => ['asset_types', 'asset_type_id'], 'make' => ['manufacturers', 'manufacturer_id'], 'status' => ['asset_statuses', 'status_id'],
        'location' => ['locations', 'location_id'], 'department' => ['departments', 'department_id'],
    ];

    /** @return list<string> the fields new equipment needs because the company requires them */
    public static function requiredForNew(): array
    {
        $required = app(Tenancy::class)->tenant()->requiredAssetFields();

        return array_values(array_filter(array_keys(RecordTypes::get('assets')['fields']), fn (string $field) => in_array(self::LISTS[$field][1] ?? $field, $required, true)));
    }

    /**
     * The statuses equipment can be given, by name: none that comes with an assignment or a disposal. Null for any other
     * field.
     *
     * @return array<string, string>|null
     */
    public static function options(string $field): ?array
    {
        return $field === 'status' ? Status::query()->active()->whereNull('role')->orderBy('sort')->orderBy('name')->pluck('name', 'name')->all() : null;
    }

    /**
     * Each MAC address a row gives is one, and its label at most 60 characters.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return ['mac_address' => [function (string $attribute, mixed $value, Closure $fail) {
            foreach (self::entries((string) $value) as [$address, $label]) {
                if (MacAddress::digits($address) === null) {
                    $fail("{$address} is not a MAC address: give 12 hexadecimal digits, like AA:BB:CC:DD:EE:FF.");
                } elseif ($label !== null && mb_strlen($label) > 60) {
                    $fail("The label of {$address} can be at most 60 characters.");
                }
            }
        }]];
    }

    /**
     * A row's values with each MAC address written as equipment shows it, when it is one, and the email of the person
     * it is assigned to in lowercase.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function clean(array $values): array
    {
        if (isset($values['mac_address'])) {
            $values['mac_address'] = self::joined(array_map(fn (array $entry) => [MacAddress::normalize($entry[0]) ?? $entry[0], $entry[1]], self::entries($values['mac_address'])));
        }
        if (isset($values['assigned_to'])) {
            $values['assigned_to'] = mb_strtolower($values['assigned_to']);
        }

        return $values;
    }

    /**
     * Narrows a query to equipment whose field holds the value, or for MAC addresses any of them, compared by its digits.
     *
     * @param  Builder<Asset>  $query
     */
    public static function whereValue(Builder $query, string $field, string $value): void
    {
        if ($field === 'mac_address') {
            $digits = array_map(fn (array $entry) => MacAddress::digits($entry[0]) ?? $entry[0], self::entries($value));
            $query->whereIn('id', AssetMacAddress::query()->whereIn('address', $digits)->select('asset_id'));

            return;
        }
        $query->where($field, $value);
    }

    /**
     * Narrows a query to equipment with no value for the field.
     *
     * @param  Builder<Asset>  $query
     */
    public static function whereBlank(Builder $query, string $field): void
    {
        if ($field === 'mac_address') {
            $query->whereNotIn('id', AssetMacAddress::query()->select('asset_id'));

            return;
        }
        $query->where(fn (Builder $q) => $q->whereNull($field)->orWhere($field, ''));
    }

    /** The equipment's value for a field, as text, or null when it has none: each of its MAC addresses with its label, by commas. */
    public static function current(Asset $asset, string $field): ?string
    {
        if ($field === 'mac_address') {
            return self::joined($asset->macAddresses()->get()->map(fn (AssetMacAddress $mac) => [$mac->formatted(), $mac->label])->all());
        }
        if ($field === 'assigned_to') {
            $holder = $asset->currentCustody?->employee_id;

            return $holder === null ? null : Employee::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($holder)->value('email');
        }
        if (isset(self::LISTS[$field])) {
            [$list, $column] = self::LISTS[$field];
            $id = $asset->getAttribute($column);

            return $id === null ? null : RecordWriters::MODELS[$list]::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($id)->value('name');
        }
        $value = $asset->getAttribute($field);

        return $value === null ? null : (string) $value;
    }

    /**
     * Whether a row's value names what equipment already holds: a list entry's name in any letter case, or MAC addresses
     * in any format it each has, with a label unless the row gives none.
     */
    public static function same(string $field, ?string $old, string $new): bool
    {
        if ($field === 'mac_address') {
            $held = self::byDigits($old);

            return $old !== null && collect(self::entries($new))->every(function (array $entry) use ($held) {
                $digits = MacAddress::digits($entry[0]);

                return $digits !== null && array_key_exists($digits, $held) && ($entry[1] === null || $held[$digits] !== null);
            });
        }

        return $old !== null && isset(self::LISTS[$field]) && mb_strtolower($old) === mb_strtolower($new);
    }

    /** Whether the equipment's value for a field can be copied over a row's: not when it lists several MAC addresses. */
    public static function copyable(string $field, string $value): bool
    {
        $entries = self::entries($value);

        return $field !== 'mac_address' || (count($entries) === 1 && MacAddress::digits($entries[0][0]) !== null);
    }

    /**
     * What a row's MAC addresses write on top of those equipment holds, as a person reads it mid sentence: "adds" the
     * ones it lacks with their labels, then "labels" each it holds whose empty label the row fills.
     *
     * @return list<string> such as "adds AA:BB:CC:DD:EE:02 (Ethernet)" and "labels AA:BB:CC:DD:EE:01 as Wi-Fi"
     */
    public static function additions(?string $old, ?string $new): array
    {
        $held = self::byDigits($old);
        $adds = [];
        $labels = [];
        foreach (self::entries($new) as [$address, $label]) {
            $digits = MacAddress::digits($address);
            if ($digits === null || ! array_key_exists($digits, $held)) {
                $adds[] = [$address, $label];
            } elseif ($held[$digits] === null && $label !== null) {
                $labels[] = 'labels '.MacAddress::format($digits)." as {$label}";
            }
        }

        return [...($adds === [] ? [] : ['adds '.self::joined($adds)]), ...$labels];
    }

    /**
     * A cell of a MAC address column as a row carries it: each address the cell lists, with the column's label in place
     * of any the cell gives, or the cell's own when the column has none.
     */
    public static function labeled(string $cell, ?string $label): string
    {
        return (string) self::joined(array_map(fn (array $entry) => [$entry[0], $label ?? $entry[1]], self::entries($cell)));
    }

    /**
     * What undoing a batch puts back in a field: the value it held before, or for MAC addresses, the ones it holds now
     * without those the batch added, and with no label on one whose empty label the batch filled, unless that label
     * changed since. The value it holds now when there is nothing to undo.
     */
    public static function undone(string $field, ?string $now, ?string $old, ?string $applied): ?string
    {
        if ($field !== 'mac_address') {
            return RecordTypes::same('assets', $field, $now, $old) ? $now : $old;
        }
        $before = self::byDigits($old);
        $wrote = self::byDigits($applied);
        $back = [];
        foreach (self::byDigits($now) as $digits => $label) {
            if (! array_key_exists($digits, $wrote) || array_key_exists($digits, $before)) {
                $filled = array_key_exists($digits, $before) && $before[$digits] === null && ($wrote[$digits] ?? null) !== null && $label === $wrote[$digits];
                $back[] = [MacAddress::format($digits), $filled ? null : $label];
            }
        }

        return self::joined($back);
    }

    /**
     * Each MAC address a value lists by commas, as given, with the label in parentheses after it, if any. A comma inside
     * the parentheses is part of the label.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    private static function entries(?string $value): array
    {
        $entries = [];
        foreach (preg_split('/,(?![^(]*\))/', (string) $value) as $entry) {
            if (trim($entry) !== '') {
                preg_match('/^(.*?)(?:\s*\((.*)\))?$/s', trim($entry), $parts);
                $label = trim($parts[2] ?? '');
                $entries[] = [trim($parts[1]), $label === '' ? null : $label];
            }
        }

        return $entries;
    }

    /**
     * The label of each MAC address a value lists, by its stored digits; one that is not a MAC address is left out.
     *
     * @return array<string, ?string>
     */
    private static function byDigits(?string $value): array
    {
        $labels = [];
        foreach (self::entries($value) as [$address, $label]) {
            if (($digits = MacAddress::digits($address)) !== null) {
                $labels[$digits] ??= $label;
            }
        }

        return $labels;
    }

    /**
     * MAC addresses with their labels as one value, or null for none.
     *
     * @param  list<array{0: string, 1: ?string}>  $entries
     */
    private static function joined(array $entries): ?string
    {
        return implode(', ', array_map(fn (array $entry) => $entry[1] === null ? $entry[0] : "{$entry[0]} ({$entry[1]})", $entries)) ?: null;
    }

    /** The row's field a refusal of the equipment write class is about, by its key: its MAC addresses, else none. */
    public static function fieldOfError(string $key): ?string
    {
        return str_starts_with($key, 'mac_addresses.') ? 'mac_address' : null;
    }

    /**
     * The equipment's whole list of MAC addresses once a row's are written: each it holds, with an empty label the row
     * gives filled, then each the row gives that it lacks. On an undo, those the undone batch wrote and the values put
     * back do not list are removed, and each listed takes the label put back.
     *
     * @param  bool  $undo  whether the values are put back by an undo
     * @param  string|null  $wrote  on an undo: the MAC addresses the undone batch wrote
     * @return list<array{id?: string, address: string, label: ?string}>
     */
    private static function macsToWrite(?string $value, ?Asset $asset, bool $undo, ?string $wrote): array
    {
        $given = self::entries($value);
        $back = self::byDigits($value);
        $removed = $undo ? array_diff_key(self::byDigits($wrote), $back) : [];
        $macs = [];
        foreach ($asset?->macAddresses()->get() ?? [] as $mac) {
            if (array_key_exists($mac->address, $removed)) {
                continue;
            }
            $label = match (true) {
                $undo => array_key_exists($mac->address, $back) ? $back[$mac->address] : $mac->label,
                default => $mac->label ?? ($back[$mac->address] ?? null),
            };
            $macs[$mac->address] = ['id' => $mac->public_id, 'address' => $mac->address, 'label' => $label];
        }
        if (! $undo) {
            foreach ($given as [$address, $label]) {
                $macs[MacAddress::digits($address) ?? $address] ??= ['address' => $address, 'label' => $label];
            }
        }

        return array_values($macs);
    }

    /** The key of the entry with this name on a named field's list, or null when the list does not have it. */
    public static function listed(string $field, string $name): ?int
    {
        return RecordWriters::MODELS[self::LISTS[$field][0]]::query()->where('name', $name)->value('id');
    }

    /**
     * The names a row's values give that are not on their lists yet.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $values
     * @return list<array{0: string, 1: string}> each one's list, as a record type, and its name
     */
    public static function unlisted(array $values): array
    {
        $unlisted = [];
        foreach (array_intersect_key($values, self::LISTS) as $field => $value) {
            if ($value['new'] !== null && self::listed($field, $value['new']) === null) {
                $unlisted[] = [self::LISTS[$field][0], $value['new']];
            }
        }

        return $unlisted;
    }

    /**
     * A row's values as the equipment write class takes them: each name as its entry's key, none clearing the field,
     * and the equipment's MAC addresses with those the row lacks added and an empty label the row gives filled. On an
     * undo, the MAC addresses the undone batch added are removed instead, unless the values put back list them, and each
     * label is the one put back. The assignment, and the status of a row that assigns the equipment or of equipment
     * someone holds, are left to handOver().
     *
     * @param  array<string, ?string>  $values
     * @param  array<string, ?string>  $undone  on an undo: the values the undone batch wrote
     * @return array<string, mixed>
     *
     * @throws ValidationException when a name is not on its list yet, or the status is Disposed, or Assigned with no
     *                             one to hold the equipment
     */
    public static function toWrite(array $values, ?Asset $asset, array $undone = []): array
    {
        $assigns = isset($values['assigned_to']) || $asset?->currentCustody?->employee_id !== null;
        unset($values['assigned_to']);
        if (array_key_exists('mac_address', $values)) {
            $values['mac_addresses'] = self::macsToWrite($values['mac_address'], $asset, array_key_exists('mac_address', $undone), $undone['mac_address'] ?? null);
            unset($values['mac_address']);
        }
        foreach (self::LISTS as $field => [, $column]) {
            if (array_key_exists($field, $values)) {
                $name = (string) $values[$field];
                $values[$column] = $values[$field] === null ? null : self::listed($field, $name)
                    ?? throw ValidationException::withMessages([$field => "The {$field} \"{$name}\" is not on the list yet. Apply its incoming update, or add it to the list, then apply this again."]);
                unset($values[$field]);
            }
        }
        if (isset($values['status_id'])) {
            $role = Status::query()->whereKey($values['status_id'])->value('role');
            if ($role === 'disposed') {
                throw ValidationException::withMessages(['status' => 'Disposing equipment has its own action. Leave Disposed out of the row.']);
            }
            if ($role === 'assigned' && ! $assigns) {
                throw ValidationException::withMessages(['status' => "The Assigned status comes with an assignment. Give the employee's email under Assigned to."]);
            }
            if ($assigns) {
                unset($values['status_id']);
            }
        }

        return $values;
    }

    /**
     * Hands the equipment to the person the row assigns it to, through custody as a hand assignment does, unless they
     * already hold it, or checks it in when the row assigns it to no one, then gives it the status the row names:
     * Assigned through custody, any other through the equipment write class. A row naming no assignment leaves whoever
     * holds it holding it.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, array{old: ?string, new: ?string}> the status it replaced and the one it has now, when the
     *                                                          hand over changed it and the row names none
     *
     * @throws ValidationException when no one at the client has the email
     */
    public static function handOver(?Actor $actor, Asset $asset, array $values): array
    {
        $before = self::current($asset->fresh(), 'status');
        self::hand($actor, $asset, $values);
        $after = self::current($asset->fresh(), 'status');

        return array_key_exists('status', $values) || $before === $after ? [] : ['status' => ['old' => $before, 'new' => $after]];
    }

    /**
     * @param  array<string, ?string>  $values
     *
     * @throws ValidationException when no one at the client has the email
     */
    private static function hand(?Actor $actor, Asset $asset, array $values): void
    {
        $email = $values['assigned_to'] ?? null;
        if ($email !== null) {
            $employee = Employee::query()->where('email', $email)->first()
                ?? throw ValidationException::withMessages(['assigned_to' => "No one at this client has the email {$email}."]);
            $asset = $asset->fresh();
            if ($asset->currentCustody?->employee_id !== $employee->getKey()) {
                app(Custody::class)->assign($asset, $employee, $actor);
            }
        } elseif (array_key_exists('assigned_to', $values) && $asset->fresh()->currentCustody?->employee_id !== null) {
            app(Custody::class)->checkIn($asset->fresh(), $actor);
        }

        $status = isset($values['status']) ? Status::query()->where('name', $values['status'])->first() : null;
        $asset = $asset->fresh();
        if ($status === null || (int) $status->getKey() === (int) $asset->status_id) {
            return;
        }
        if ($status->role === 'assigned') {
            Authorize::to($actor, 'assets.assign');
            app(Custody::class)->move($asset, ['status_id' => $status->getKey()], $actor);
        } else {
            app(SaveAsset::class)($actor, $asset, ['status_id' => $status->getKey()]);
        }
    }
}
