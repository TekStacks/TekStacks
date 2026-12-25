<?php

namespace App\Imports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Records placed at locations, as a row carries them: their location by name, or none for a record at every location.
 * Its key is used once per location, so a row is matched to the record with its key at its location. A row naming none
 * matches the one record with its key wherever it is, or, when several have it, the one at every location.
 */
abstract class IncomingPlacedRecords extends IncomingRecords
{
    public const LISTS = ['location' => ['locations', 'location_ids']];

    /** The field a row names the record by, used once per location. */
    public const KEY = '';

    /** @return class-string<Model> the model of the records */
    abstract protected static function model(): string;

    /** A row's key as the records store it. */
    protected static function stored(string $key): string
    {
        return $key;
    }

    /**
     * The source's own id for the record a row names, by its key and location together.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        $key = static::KEY;

        return isset($values[$key]) ? [$key => "{$key}:{$values[$key]}".(isset($values['location']) ? " at {$values['location']}" : '')] : [];
    }

    /**
     * The record with the row's key at the row's location, and the field it matched on. A row naming no location
     * matches the only record with its key, else the one at every location.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?Model, 1: ?string}
     */
    public static function matching(array $values): array
    {
        if (! isset($values[static::KEY])) {
            return [null, null];
        }
        $query = static::model()::query()->where(static::KEY, static::stored($values[static::KEY]));
        if (isset($values['location'])) {
            $location = static::listed('location', $values['location']);
            if ($location === null) {
                return [null, null];
            }
            static::whereAt($query, $location);
        } elseif ((clone $query)->count() !== 1) {
            static::whereEverywhere($query);
        }
        $record = $query->first();

        return [$record, $record === null ? null : static::KEY];
    }

    /**
     * Narrows a query to records at the location.
     *
     * @param  Builder<Model>  $query
     */
    protected static function whereAt(Builder $query, int $location): void
    {
        $query->whereHas('locations', fn (Builder $q) => $q->whereKey($location));
    }

    /**
     * Narrows a query to records at every location.
     *
     * @param  Builder<Model>  $query
     */
    protected static function whereEverywhere(Builder $query): void
    {
        $query->whereDoesntHave('locations');
    }

    /** @return list<string> the names of the locations the record is at */
    protected static function locationNames(Model $record): array
    {
        return $record->locations()->pluck('name')->all();
    }

    /** The record's value for a field, as text: its locations as a JSON list of their names, or null when it has none. */
    public static function current(Model $record, string $field): ?string
    {
        if ($field === 'location') {
            $names = static::locationNames($record);

            return $names === [] ? null : json_encode($names);
        }

        return parent::current($record, $field);
    }

    /** Whether a row's value says what the record already holds: the whole name of one of its locations, in any letter case. */
    public static function same(string $field, ?string $old, string $new): bool
    {
        if ($field === 'location') {
            return in_array(mb_strtolower($new), array_map(mb_strtolower(...), self::names($old)), true);
        }

        return parent::same($field, $old, $new);
    }

    /** A value as a person reads it: the record's locations one after another. */
    public static function shown(string $field, ?string $value): ?string
    {
        return $field === 'location' && is_array($value === null ? null : json_decode($value, true)) ? implode(', ', self::names($value)) : parent::shown($field, $value);
    }

    /** @return list<string> the location names current() gives, none when it gives none */
    private static function names(?string $current): array
    {
        $names = $current === null ? null : json_decode($current, true);

        return is_array($names) ? array_values(array_filter($names, is_string(...))) : [];
    }

    /**
     * A row's values as the record's write class takes them: its location as the one it is at, none placing it at every
     * location.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when the location is not on the list yet
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        if (array_key_exists('location', $values)) {
            $values['location_ids'] = $values['location'] === null ? [] : [self::listedOrRefused('location', (string) $values['location'])];
            unset($values['location']);
        }

        return $values;
    }
}
