<?php

namespace App\Network;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Where a VLAN or subnet is: the locations in its pivot table, where none means every location. */
final class Placement
{
    /**
     * Narrows $query to records keyed by $column with no rows in $pivot (every location), or one at any of
     * $locationIds. With no locations given, nothing is narrowed: every record is somewhere among every location.
     *
     * @param  list<int>  $locationIds
     */
    public static function at(Builder|QueryBuilder $query, string $column, string $pivot, string $key, array $locationIds): void
    {
        if ($locationIds === []) {
            return;
        }
        $query->where(fn ($q) => $q->whereNotIn($column, DB::table($pivot)->select($key))
            ->orWhereIn($column, DB::table($pivot)->whereIn('location_id', $locationIds)->select($key)));
    }

    /** The locations' names in order, or "Every location". */
    public static function names(iterable $locations): string
    {
        $names = collect($locations)->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return $names->isEmpty() ? 'Every location' : $names->join(', ');
    }
}
