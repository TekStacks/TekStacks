<?php

namespace App\Imports;

use App\Assets\Custody;
use App\Assets\MacAddress;
use App\Assets\SaveAsset;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\Status;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Equipment as a row carries it: its type, make, status, location and department by name, its MAC address, and the
 * email of the person it is assigned to. Reads equipment's value for a field as a row would carry it, and turns a row's
 * values into what the equipment write class takes.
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
     * A row's values with its MAC address written as equipment stores it, when it is one, and the email of the person
     * it is assigned to in lowercase.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function clean(array $values): array
    {
        if (isset($values['mac_address'])) {
            $values['mac_address'] = MacAddress::normalize($values['mac_address']) ?? $values['mac_address'];
        }
        if (isset($values['assigned_to'])) {
            $values['assigned_to'] = mb_strtolower($values['assigned_to']);
        }

        return $values;
    }

    /**
     * Narrows a query to equipment whose field holds the value, a MAC address compared by its digits.
     *
     * @param  Builder<Asset>  $query
     */
    public static function whereValue(Builder $query, string $field, string $value): void
    {
        if ($field === 'mac_address') {
            $query->whereRaw(MacAddress::storedDigitsSql().' = ?', [str_replace(':', '', $value)]);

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
            $query->whereRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(specs, '$.mac_address')), '') IS NULL");

            return;
        }
        $query->where(fn (Builder $q) => $q->whereNull($field)->orWhere($field, ''));
    }

    /** The equipment's value for a field, as text, or null when it has none. */
    public static function current(Asset $asset, string $field): ?string
    {
        if ($field === 'mac_address') {
            return $asset->specs['mac_address'] ?? null;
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

    /** Whether a row's value names what equipment already holds: a list entry's name in any letter case. */
    public static function same(string $field, ?string $old, string $new): bool
    {
        return $old !== null && isset(self::LISTS[$field]) && mb_strtolower($old) === mb_strtolower($new);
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
     * and the MAC address in the equipment's specs as JSON. The assignment, and the status of a row that assigns the equipment or of equipment
     * someone holds, are left to handOver().
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when a name is not on its list yet, or the status is Disposed, or Assigned with no
     *                             one to hold the equipment
     */
    public static function toWrite(array $values, ?Asset $asset): array
    {
        $assigns = isset($values['assigned_to']) || $asset?->currentCustody?->employee_id !== null;
        unset($values['assigned_to']);
        if (array_key_exists('mac_address', $values)) {
            $values['specs'] = json_encode([...$asset?->specs ?? [], 'mac_address' => $values['mac_address']]);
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
