<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Laravel's Schema helpers read one table per query, and on the shared MariaDB each information_schema query is slow,
 * so a loop over every table with them stalls exports and purges for an hour.
 */
final class DatabaseSchema
{
    /** @return Collection<int, string> */
    public function tables(): Collection
    {
        return collect(SchemaMap::columns())->keys();
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        return SchemaMap::columns()[$table] ?? [];
    }

    public function nullable(string $table, string $column): bool
    {
        return SchemaMap::nullable($table, $column);
    }

    public function hasColumn(string $table, string $column): bool
    {
        return SchemaMap::hasColumn($table, $column);
    }

    /** @return list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}> */
    public function foreignKeys(string $table): array
    {
        return SchemaMap::foreignKeys($table);
    }
}
