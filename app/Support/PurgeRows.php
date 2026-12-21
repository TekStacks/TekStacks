<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes every row whose $column holds $value, in every table that has the column, and first the rows in tables
 * without it that point at those rows (ports, seats, checklist steps, role grants), deepest first. Used for a whole
 * account (tenant_id) and for one client (organization_id). Run inside a transaction with foreign keys off, so
 * nothing cascades on its own.
 */
final class PurgeRows
{
    /**
     * @param  list<string>  $skip  tables left alone, such as the owner's own table
     * @param  DatabaseSchema|null  $schema  a schema the caller already read, so it is not read twice
     */
    public function purge(string $column, int $value, array $skip = [], ?DatabaseSchema $schema = null): void
    {
        $schema ??= new DatabaseSchema;
        $tables = $schema->tables()->reject(fn (string $t) => in_array($t, $skip, true));
        $owned = $tables->filter(fn (string $table) => $schema->hasColumn($table, $column))->values();
        $children = $tables->diff($owned)->mapWithKeys(fn (string $table) => [$table => collect($schema->foreignKeys($table))
            ->filter(fn (array $key) => count($key['columns']) === 1)->values()->all()]);

        foreach ($owned as $table) {
            $this->deleteChildren($children, $table, DB::table($table)->where($column, $value));
        }
        foreach ($owned as $table) {
            DB::table($table)->where($column, $value)->delete();
        }
    }

    /**
     * @param  Collection<string, list<array<string, mixed>>>  $children  foreign keys by table
     * @param  list<string>  $path  tables already on this branch, so a cycle stops
     */
    private function deleteChildren(Collection $children, string $parent, Builder $doomed, array $path = []): void
    {
        foreach ($children as $table => $keys) {
            if ($table === $parent || in_array($table, $path, true)) {
                continue;
            }
            foreach ($keys as $key) {
                if ($key['foreign_table'] !== $parent) {
                    continue;
                }
                $rows = DB::table($table)->whereIn($key['columns'][0], (clone $doomed)->select($key['foreign_columns'][0]));
                $this->deleteChildren($children, $table, $rows, [...$path, $parent]);
                (clone $rows)->delete();
            }
        }
    }
}
