<?php

namespace App\Imports;

use App\Models\Employee;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Employees as a row carries them: their location and department by name, and their email in lowercase. Reads an
 * employee's value for a field as a row would carry it, and turns a row's values into what the employee write class
 * takes.
 */
final class IncomingEmployees
{
    /** @var array<string, array{0: string, 1: string}> each named field: the record type of its list, and the column naming the entry */
    public const LISTS = ['location' => ['locations', 'location_id'], 'department' => ['departments', 'department_id']];

    /**
     * A row's values with the email in lowercase, and a first and last name joined into the name when the row has no
     * name of its own.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function clean(array $values): array
    {
        $joined = trim(($values['first_name'] ?? '').' '.($values['last_name'] ?? ''));
        unset($values['first_name'], $values['last_name']);
        if (! isset($values['name']) && $joined !== '') {
            $values = ['name' => $joined, ...$values];
        }
        if (isset($values['email'])) {
            $values['email'] = mb_strtolower($values['email']);
        }

        return $values;
    }

    /**
     * Narrows a query to employees whose field holds the value.
     *
     * @param  Builder<Employee>  $query
     */
    public static function whereValue(Builder $query, string $field, string $value): void
    {
        $query->where($field, $value);
    }

    /**
     * Narrows a query to employees with no value for the field.
     *
     * @param  Builder<Employee>  $query
     */
    public static function whereBlank(Builder $query, string $field): void
    {
        $query->where(fn (Builder $q) => $q->whereNull($field)->orWhere($field, ''));
    }

    /** The employee's value for a field, as text (a yes or no as 1 or 0), or null when they have none. */
    public static function current(Employee $employee, string $field): ?string
    {
        if (isset(self::LISTS[$field])) {
            [$list, $column] = self::LISTS[$field];
            $id = $employee->getAttribute($column);

            return $id === null ? null : RecordWriters::MODELS[$list]::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($id)->value('name');
        }
        $value = $employee->getAttribute($field);

        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /** Whether a row's value names what the employee already has: a list entry's name in any letter case. */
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
     * A row's values as the employee write class takes them: each name as its entry's key, none clearing the field.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when a name is not on its list yet
     */
    public static function toWrite(array $values, ?Employee $employee): array
    {
        foreach (self::LISTS as $field => [, $column]) {
            if (array_key_exists($field, $values)) {
                $name = (string) $values[$field];
                $values[$column] = $values[$field] === null ? null : self::listed($field, $name)
                    ?? throw ValidationException::withMessages([$field => "The {$field} \"{$name}\" is not on the list yet. Apply its incoming update, or add it to the list, then apply this again."]);
                unset($values[$field]);
            }
        }

        return $values;
    }
}
