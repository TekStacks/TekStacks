<?php

namespace App\Imports;

use App\Models\Asset;
use App\Tenancy\OrganizationScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Records as a row carries them: list entries by name, a choice by its key or its label, a date as a day and a number
 * as a number. Reads a record's value for a field as a row would carry it, and turns a row's values into what the
 * record type's write class takes. Each record type names its lists, choices, dates and numbers.
 */
abstract class IncomingRecords
{
    /** @var array<string, array{0: string, 1: string}> each named field: the record type of its list, and the column naming the entry */
    public const LISTS = [];

    /** @var array<string, array<string, string>> each choice field: its choices, label by key */
    public const CHOICES = [];

    /** @var list<string> */
    public const DATES = [];

    /** @var list<string> */
    public const NUMBERS = [];

    /**
     * A row's values with each choice given by its label as its key.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function clean(array $values): array
    {
        foreach (array_intersect_key(static::CHOICES, $values) as $field => $choices) {
            if (! isset($choices[$values[$field]])) {
                $key = array_search(mb_strtolower($values[$field]), array_map(mb_strtolower(...), $choices), true);
                $values[$field] = $key === false ? $values[$field] : (string) $key;
            }
        }

        return $values;
    }

    /**
     * Each choice field held to its choices, refused with their labels so the file can be fixed.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return array_map(fn (array $choices) => [function (string $attribute, mixed $value, Closure $fail) use ($choices) {
            if (! in_array((string) $value, array_map(strval(...), array_keys($choices)), true)) {
                $fail(':Attribute must be one of: '.implode(', ', $choices).'.');
            }
        }], static::CHOICES);
    }

    /**
     * Narrows a query to records whose field holds the value.
     *
     * @param  Builder<Model>  $query
     */
    public static function whereValue(Builder $query, string $field, string $value): void
    {
        $query->where($field, $value);
    }

    /**
     * Narrows a query to records with no value for the field.
     *
     * @param  Builder<Model>  $query
     */
    public static function whereBlank(Builder $query, string $field): void
    {
        $query->where(fn (Builder $q) => $q->whereNull($field)->orWhere($field, ''));
    }

    /** The record's value for a field, as text, or null when it has none. */
    public static function current(Model $record, string $field): ?string
    {
        if (isset(static::LISTS[$field])) {
            [$list, $column] = static::LISTS[$field];
            $id = $record->getAttribute($column);

            return $id === null ? null : RecordWriters::MODELS[$list]::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($id)->value('name');
        }
        $value = $record->getAttribute($field);

        return match (true) {
            $value === null => null,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => (string) $value,
        };
    }

    /** Whether a row's value says what the record already holds: a list entry's name in any letter case, a day or a number. */
    public static function same(string $field, ?string $old, string $new): bool
    {
        if ($old === null) {
            return false;
        }

        return match (true) {
            isset(static::LISTS[$field]) => mb_strtolower($old) === mb_strtolower($new),
            in_array($field, static::NUMBERS, true) => is_numeric($old) && is_numeric($new) && (float) $old === (float) $new,
            in_array($field, static::DATES, true) => self::day($old) !== null && self::day($old) === self::day($new),
            default => false,
        };
    }

    /** A value as a person reads it: a choice by its label, the rest as is. */
    public static function shown(string $field, ?string $value): ?string
    {
        return $value === null ? null : (static::CHOICES[$field][$value] ?? $value);
    }

    /** The key of the entry with this name on a named field's list, or null when the list does not have it. */
    public static function listed(string $field, string $name): ?int
    {
        return RecordWriters::MODELS[static::LISTS[$field][0]]::query()->where('name', $name)->value('id');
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
        foreach (array_intersect_key($values, static::LISTS) as $field => $value) {
            if ($value['new'] !== null && static::listed($field, $value['new']) === null) {
                $unlisted[] = [static::LISTS[$field][0], $value['new']];
            }
        }

        return $unlisted;
    }

    /**
     * A row's values as the write class takes them: each name as its entry's key, none clearing the field.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when a name is not on its list yet
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        foreach (static::LISTS as $field => [, $column]) {
            if (array_key_exists($field, $values)) {
                $values[$column] = $values[$field] === null ? null : static::listedOrRefused($field, (string) $values[$field]);
                unset($values[$field]);
            }
        }

        return $values;
    }

    /**
     * The key of the entry with this name on a named field's list.
     *
     * @throws ValidationException when the list does not have it yet
     */
    protected static function listedOrRefused(string $field, string $name): int
    {
        $list = RecordTypes::noun(static::LISTS[$field][0]);

        return static::listed($field, $name)
            ?? throw ValidationException::withMessages([$field => "The {$list} \"{$name}\" is not on the list yet. Apply its incoming update, or add it to the list, then apply this again."]);
    }

    /** The equipment with the serial number, else the asset tag, or null. */
    protected static function equipmentBySerialOrTag(string $value): ?Asset
    {
        return Asset::query()->where('serial_number', $value)->first() ?? Asset::query()->where('asset_tag', $value)->first();
    }

    private static function day(string $value): ?string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
