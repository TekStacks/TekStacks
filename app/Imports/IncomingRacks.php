<?php

namespace App\Imports;

use App\Models\Rack;

/**
 * Racks as a row carries them: their location by name, their type and numbering by key or name, and sizes as numbers.
 * A name is used once per location, so a row is matched to the rack with its name at its location. A row naming none
 * matches the one rack with its name wherever it is, or, when several have it, the one at no location.
 */
final class IncomingRacks extends IncomingRecords
{
    public const LISTS = ['location' => ['locations', 'location_id']];

    public const CHOICES = ['type' => Rack::TYPES, 'numbering' => ['bottom' => 'Bottom', 'top' => 'Top']];

    public const NUMBERS = ['height_u', 'usable_u', 'depth_in'];

    /**
     * The source's own id for the rack a row names, by its name and location together.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['name']) ? ['name' => "name:{$values['name']}".(isset($values['location']) ? " at {$values['location']}" : '')] : [];
    }

    /**
     * The rack with the row's name at the row's location, and the field it matched on. A row naming no location matches
     * the only rack with its name, else the one at no location.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?Rack, 1: ?string}
     */
    public static function matching(array $values): array
    {
        if (! isset($values['name'])) {
            return [null, null];
        }
        $query = Rack::query()->where('name', $values['name']);
        if (isset($values['location'])) {
            $location = self::listed('location', $values['location']);
            if ($location === null) {
                return [null, null];
            }
            $query->where('location_id', $location);
        } elseif ((clone $query)->count() !== 1) {
            $query->whereNull('location_id');
        }
        $rack = $query->first();

        return [$rack, $rack === null ? null : 'name'];
    }
}
