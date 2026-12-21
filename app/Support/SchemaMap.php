<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * On a MariaDB host with many schemas, Schema::hasColumn() and Schema::getForeignKeys() per table take seconds each.
 * Kept per database and per migration, so a migration run while a worker is alive is read again.
 */
final class SchemaMap
{
    /** @var array<string, array{columns: array<string, list<string>>, nullable: array<string, array<string, bool>>, keys: array<string, list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}>>}> */
    private static array $maps = [];

    /** @return array<string, list<string>> column names by table, in the tables' order, for every base table */
    public static function columns(): array
    {
        return self::map()['columns'];
    }

    /** @return list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}> */
    public static function foreignKeys(string $table): array
    {
        return self::map()['keys'][$table] ?? [];
    }

    /** Whether the column may be null; true for a column the table does not have. */
    public static function nullable(string $table, string $column): bool
    {
        return self::map()['nullable'][$table][$column] ?? true;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return in_array(strtolower($column), array_map('strtolower', self::map()['columns'][$table] ?? []), true);
    }

    /** @return array{columns: array<string, list<string>>, nullable: array<string, array<string, bool>>, keys: array<string, list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}>>} */
    private static function map(): array
    {
        $database = DB::connection()->getDatabaseName();
        $key = $database.'|'.DB::table(config('database.migrations.table', 'migrations'))->max('id');

        return self::$maps[$key] ??= [...self::readColumns($database), 'keys' => self::readKeys($database)];
    }

    /** @return array{columns: array<string, list<string>>, nullable: array<string, array<string, bool>>} */
    private static function readColumns(string $database): array
    {
        $rows = DB::select('select c.table_name as `table`, c.column_name as `column`, c.is_nullable as `nullable` from information_schema.columns c '
            .'join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name '
            ."where c.table_schema = ? and t.table_type in ('BASE TABLE', 'SYSTEM VERSIONED') "
            .'order by c.table_name, c.ordinal_position', [$database]);

        $columns = $nullable = [];
        foreach ($rows as $row) {
            $columns[$row->table][] = $row->column;
            $nullable[$row->table][$row->column] = $row->nullable === 'YES';
        }

        return ['columns' => $columns, 'nullable' => $nullable];
    }

    /**
     * @return array<string, list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}>>
     */
    private static function readKeys(string $database): array
    {
        $rows = DB::select('select table_name as `table`, constraint_name as `name`, column_name as `column`, '
            .'referenced_table_name as `foreign_table`, referenced_column_name as `foreign_column` '
            .'from information_schema.key_column_usage where table_schema = ? and referenced_table_name is not null '
            .'order by table_name, constraint_name, ordinal_position', [$database]);

        $keys = [];
        foreach ($rows as $row) {
            $key = &$keys[$row->table][$row->name];
            $key ??= ['columns' => [], 'foreign_table' => $row->foreign_table, 'foreign_columns' => []];
            $key['columns'][] = $row->column;
            $key['foreign_columns'][] = $row->foreign_column;
            unset($key);
        }

        return array_map('array_values', $keys);
    }
}
